<?php

namespace NWAI\Spell_Checker;

use NWAI\AI_Router;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Spell/grammar checking logic.
 * Primary: AI-powered via provider rotation.
 * Fallback: PHP pspell extension.
 */
class Spell_Check {

    private array $custom_dictionary;

    public function __construct() {
        $this->custom_dictionary = get_option( '9w_ai_custom_dictionary', [] );
    }

    /**
     * Check text for spelling/grammar errors.
     *
     * @param string $text     The text to check.
     * @param string $language Language code (e.g. 'en', 'fr').
     * @return array List of errors [ original, suggestion, type, context ].
     */
    public function check( string $text, string $language ): array {
        if ( empty( trim( $text ) ) ) {
            return [];
        }

        // Split into chunks to stay within token limits (~2000 words per chunk).
        $chunks = $this->split_into_chunks( $text, 2000 );
        $errors = [];

        foreach ( $chunks as $chunk ) {
            try {
                $chunk_errors = $this->check_with_ai( $chunk, $language );
                $errors       = array_merge( $errors, $chunk_errors );
            } catch ( \RuntimeException $e ) {
                // AI unavailable — try pspell fallback.
                $chunk_errors = $this->check_with_pspell( $chunk, $language );
                $errors       = array_merge( $errors, $chunk_errors );
            }
        }

        // Filter out custom dictionary words.
        $errors = $this->filter_custom_dictionary( $errors, $language );

        return $errors;
    }

    /**
     * AI-powered spell check using provider rotation.
     */
    private function check_with_ai( string $text, string $language ): array {
        $dictionary_note = '';
        if ( ! empty( $this->custom_dictionary ) ) {
            $words = $this->get_dictionary_words();
            if ( ! empty( $words ) ) {
                $dictionary_note = "\n\nCustom dictionary (do NOT flag these words as errors): " . implode( ', ', $words );
            }
        }

        $prompt = <<<PROMPT
Check the following text for spelling and grammar errors.
Language: {$language}.
Return ONLY a JSON array of errors found. Each error should have:
- "original": the incorrect text
- "suggestion": the corrected text
- "type": "spelling" | "grammar" | "punctuation"
- "context": the sentence containing the error

If no errors are found, return an empty array: []
Return ONLY valid JSON, no explanations or markdown code fences.{$dictionary_note}

Text to check:
{$text}
PROMPT;

        $router   = new AI_Router();
        $provider = $router->get_available_provider();
        $response = $provider->generate_text( $prompt, [
            'max_tokens'  => 2000,
            'temperature' => 0.1,
        ] );

        return $this->parse_ai_response( $response['text'] ?? '' );
    }

    /**
     * Parse AI JSON response into error array.
     */
    private function parse_ai_response( string $text ): array {
        // Strip markdown code fences if present.
        $text = preg_replace( '/^```(?:json)?\s*/m', '', $text );
        $text = preg_replace( '/\s*```$/m', '', $text );
        $text = trim( $text );

        $data = json_decode( $text, true );

        if ( ! is_array( $data ) ) {
            return [];
        }

        $errors = [];
        foreach ( $data as $item ) {
            if ( ! is_array( $item ) || empty( $item['original'] ) ) {
                continue;
            }
            $errors[] = [
                'original'   => sanitize_text_field( $item['original'] ),
                'suggestion' => sanitize_text_field( $item['suggestion'] ?? '' ),
                'type'       => in_array( $item['type'] ?? '', [ 'spelling', 'grammar', 'punctuation' ], true )
                    ? $item['type']
                    : 'spelling',
                'context'    => sanitize_text_field( $item['context'] ?? '' ),
            ];
        }

        return $errors;
    }

    /**
     * Fallback: check spelling with PHP pspell extension.
     */
    private function check_with_pspell( string $text, string $language ): array {
        if ( ! function_exists( 'pspell_new' ) ) {
            return [];
        }

        $lang_map = [
            'en' => 'en',
            'fr' => 'fr',
            'de' => 'de',
            'es' => 'es',
            'it' => 'it',
            'nl' => 'nl',
            'pt' => 'pt',
        ];

        $pspell_lang = $lang_map[ $language ] ?? 'en';

        $pspell = @pspell_new( $pspell_lang, '', '', 'utf-8' );
        if ( ! $pspell ) {
            return [];
        }

        // Add custom dictionary words.
        $dict_words = $this->get_dictionary_words();
        foreach ( $dict_words as $word ) {
            pspell_add_to_session( $pspell, $word );
        }

        $errors    = [];
        $sentences = preg_split( '/(?<=[.!?])\s+/', $text );

        foreach ( $sentences as $sentence ) {
            $words = preg_split( '/\s+/', $sentence );
            foreach ( $words as $word ) {
                // Strip punctuation for checking.
                $clean = preg_replace( '/[^\p{L}\p{N}\'-]/u', '', $word );
                if ( mb_strlen( $clean ) < 2 ) {
                    continue;
                }

                if ( ! pspell_check( $pspell, $clean ) ) {
                    $suggestions = pspell_suggest( $pspell, $clean );
                    $errors[]    = [
                        'original'   => $clean,
                        'suggestion' => ! empty( $suggestions ) ? $suggestions[0] : '',
                        'type'       => 'spelling',
                        'context'    => mb_substr( trim( $sentence ), 0, 200 ),
                    ];
                }
            }
        }

        return $errors;
    }

    /**
     * Filter out errors for words in the custom dictionary.
     */
    private function filter_custom_dictionary( array $errors, string $language ): array {
        $dict_words = $this->get_dictionary_words();
        if ( empty( $dict_words ) ) {
            return $errors;
        }

        $dict_lower = array_map( 'mb_strtolower', $dict_words );

        return array_values( array_filter( $errors, function ( $error ) use ( $dict_lower ) {
            return ! in_array( mb_strtolower( $error['original'] ), $dict_lower, true );
        } ) );
    }

    /**
     * Get all custom dictionary words + Site Profile glossary terms.
     */
    private function get_dictionary_words(): array {
        $words = array_keys( $this->custom_dictionary );

        // Merge glossary terms from Site Profile.
        $profile = get_option( '9w_ai_site_profile', [] );
        if ( ! empty( $profile['domain_terms'] ) && is_array( $profile['domain_terms'] ) ) {
            $words = array_unique( array_merge( $words, $profile['domain_terms'] ) );
        }

        return $words;
    }

    /**
     * Split text into chunks of approximately $max_words words.
     */
    private function split_into_chunks( string $text, int $max_words ): array {
        $words  = preg_split( '/\s+/', $text );
        $chunks = [];

        for ( $i = 0; $i < count( $words ); $i += $max_words ) {
            $chunk = implode( ' ', array_slice( $words, $i, $max_words ) );
            if ( ! empty( trim( $chunk ) ) ) {
                $chunks[] = $chunk;
            }
        }

        return $chunks ?: [ $text ];
    }
}
