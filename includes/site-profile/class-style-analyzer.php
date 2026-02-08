<?php

namespace NWAI\Site_Profile;

use NWAI\AI_Router;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Analyzes existing published content to extract a writing style profile.
 * Uses a sampling strategy to stay within AI token limits.
 */
class Style_Analyzer {

    /**
     * Run the full analysis and store results.
     *
     * @return array Analysis results keyed by language.
     */
    public function analyze(): array {
        $samples  = $this->collect_samples();
        $analysis = $this->run_analysis( $samples );

        update_option( '9w_ai_learned_style', $analysis );
        update_option( '9w_ai_style_analyzed_at', current_time( 'mysql' ) );

        return $analysis;
    }

    /**
     * Collect a representative sample of content from the site.
     *
     * @return array List of samples with post_type, title, content, language.
     */
    private function collect_samples(): array {
        $samples    = [];
        $post_types = get_post_types( [ 'public' => true ] );

        foreach ( $post_types as $type ) {
            if ( 'attachment' === $type ) {
                continue;
            }

            $posts = get_posts( [
                'post_type'   => $type,
                'post_status' => 'publish',
                'numberposts' => 10,
                'orderby'     => 'rand',
            ] );

            foreach ( $posts as $post ) {
                $content = $post->post_content;

                // Include ACF text fields if available.
                if ( function_exists( 'get_fields' ) ) {
                    $fields = get_fields( $post->ID );
                    if ( is_array( $fields ) ) {
                        $content .= "\n\n" . $this->extract_text_fields( $fields );
                    }
                }

                // Only include posts with substantial content (>50 words).
                $stripped = wp_strip_all_tags( $content );
                if ( str_word_count( $stripped ) > 50 ) {
                    $samples[] = [
                        'post_type' => $type,
                        'title'     => $post->post_title,
                        'content'   => $stripped,
                        'language'  => $this->get_post_language( $post->ID ),
                    ];
                }
            }
        }

        // Cap total samples to control token usage.
        return array_slice( $samples, 0, 30 );
    }

    /**
     * Send samples to AI for style analysis.
     *
     * @return array Analysis results keyed by language code.
     */
    private function run_analysis( array $samples ): array {
        if ( empty( $samples ) ) {
            return [];
        }

        // Group by language.
        $by_language = [];
        foreach ( $samples as $s ) {
            $by_language[ $s['language'] ][] = $s;
        }

        $results = [];

        foreach ( $by_language as $lang => $lang_samples ) {
            // Compile a representative text block (truncate each sample to ~500 chars).
            $text_block = '';
            foreach ( $lang_samples as $sample ) {
                $text_block .= "--- {$sample['post_type']}: {$sample['title']} ---\n";
                $text_block .= mb_substr( $sample['content'], 0, 500 ) . "\n\n";
            }

            $prompt = $this->build_analysis_prompt( $text_block, $lang );

            try {
                $router   = new AI_Router();
                $provider = $router->get_available_provider();
                $response = $provider->generate_text( $prompt, [
                    'max_tokens'  => 1500,
                    'temperature' => 0.3,
                ] );

                $results[ $lang ] = $this->parse_analysis_response( $response['text'] ?? '' );
            } catch ( \RuntimeException $e ) {
                $results[ $lang ] = [
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    /**
     * Build the analysis prompt.
     */
    private function build_analysis_prompt( string $text_block, string $lang ): string {
        return <<<PROMPT
Analyze the writing style of the following website content (language: {$lang}).

Return a JSON object with these keys:
{
  "style_summary": "2-3 sentence natural language description of the overall writing style, suitable for instructing another AI to write in the same style",
  "tone": "1-3 adjectives describing the tone",
  "formality_level": "casual|semi_formal|formal",
  "avg_sentence_length": "short|medium|long|mixed",
  "vocabulary_level": "simple|moderate|advanced|technical",
  "common_patterns": ["list of recurring structural patterns"],
  "signature_phrases": ["recurring phrases or expressions unique to this site"],
  "perspective": "first_person|second_person|third_person|mixed",
  "punctuation_habits": "description of punctuation tendencies",
  "domain_terms_detected": ["domain-specific terms used naturally in the text"]
}

Analyze ONLY the style, not the content/topics. The goal is to capture the *voice* so future content can match it.

Return ONLY valid JSON, no explanations or markdown code fences.

Content to analyze:
{$text_block}
PROMPT;
    }

    /**
     * Parse the AI's JSON response into a structured array.
     */
    private function parse_analysis_response( string $text ): array {
        // Strip markdown code fences if present.
        $text = preg_replace( '/^```(?:json)?\s*/m', '', $text );
        $text = preg_replace( '/\s*```$/m', '', $text );
        $text = trim( $text );

        $data = json_decode( $text, true );

        if ( ! is_array( $data ) ) {
            return [
                'style_summary' => $text, // Use raw text as fallback.
                'parse_error'   => true,
            ];
        }

        // Ensure expected keys exist with sensible defaults.
        return [
            'style_summary'        => $data['style_summary'] ?? '',
            'tone'                 => $data['tone'] ?? '',
            'formality_level'      => $data['formality_level'] ?? 'semi_formal',
            'avg_sentence_length'  => $data['avg_sentence_length'] ?? 'mixed',
            'vocabulary_level'     => $data['vocabulary_level'] ?? 'moderate',
            'common_patterns'      => (array) ( $data['common_patterns'] ?? [] ),
            'signature_phrases'    => (array) ( $data['signature_phrases'] ?? [] ),
            'perspective'          => $data['perspective'] ?? 'mixed',
            'punctuation_habits'   => $data['punctuation_habits'] ?? '',
            'domain_terms_detected' => (array) ( $data['domain_terms_detected'] ?? [] ),
        ];
    }

    /**
     * Get the language of a post (Polylang → WPML → site locale).
     */
    private function get_post_language( int $post_id ): string {
        // Polylang.
        if ( function_exists( 'pll_get_post_language' ) ) {
            $lang = pll_get_post_language( $post_id, 'slug' );
            if ( $lang ) {
                return $lang;
            }
        }

        // WPML.
        if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
            $lang_details = apply_filters( 'wpml_post_language_details', null, $post_id );
            if ( is_array( $lang_details ) && ! empty( $lang_details['language_code'] ) ) {
                return $lang_details['language_code'];
            }
        }

        // Fallback: site locale.
        return substr( get_locale(), 0, 2 );
    }

    /**
     * Recursively extract text values from ACF fields array.
     */
    private function extract_text_fields( array $fields, int $depth = 0 ): string {
        if ( $depth > 3 ) {
            return '';
        }

        $text = '';
        foreach ( $fields as $value ) {
            if ( is_string( $value ) && mb_strlen( $value ) > 20 ) {
                $text .= $value . "\n";
            } elseif ( is_array( $value ) ) {
                $text .= $this->extract_text_fields( $value, $depth + 1 );
            }
        }

        return $text;
    }
}
