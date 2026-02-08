<?php

namespace NWAI\Site_Profile;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Style Guide compiler — merges site profile, manual style settings,
 * and (Phase 3) learned style into a single prompt block.
 */
class Style_Guide {

    private Site_Profile $profile;
    private array $style;
    private array $learned;

    public function __construct() {
        $this->profile = new Site_Profile();
        $this->style   = get_option( '9w_ai_style_settings', [] );
        $this->learned = get_option( '9w_ai_learned_style', [] );
    }

    /**
     * Compile the full style context for a given post.
     *
     * @param int    $post_id  The post being edited.
     * @param string $language Target language code.
     * @return string Style instructions block for the AI prompt.
     */
    public function compile( int $post_id, string $language ): string {
        $source = $this->style['style_source'] ?? 'settings';
        $output = [];

        // 1. Site identity (always included — delegates to Site_Profile).
        $identity_block = $this->profile->compile_prompt_block();
        if ( $identity_block ) {
            $output[] = $identity_block;
        }

        // 2. Learned style (when source is 'learned' or 'blend').
        if ( 'learned' === $source || 'blend' === $source ) {
            $learned_block = $this->compile_learned_block( $language );
            if ( $learned_block ) {
                $output[] = '';
                $output[] = $learned_block;
            }
        }

        // 3. Manual style settings (when source is 'settings' or 'blend').
        if ( 'settings' === $source || 'blend' === $source ) {
            $style_block    = $this->compile_style_block();
            $patterns_block = $this->compile_patterns_block();

            if ( $style_block || $patterns_block ) {
                $output[] = '';
                $combined = $style_block;
                if ( $patterns_block ) {
                    $combined .= ( $combined ? "\n" : "WRITING STYLE:\n" ) . $patterns_block;
                }
                $output[] = $combined;
            }
        }

        // 4. Per-post-type overrides (always applied).
        $post_type = get_post_type( $post_id );
        $override_block = $this->compile_post_type_override( $post_type ?: 'post' );
        if ( $override_block ) {
            $output[] = '';
            $output[] = $override_block;
        }

        return implode( "\n", $output );
    }

    /**
     * Compile learned style analysis into prompt text.
     */
    private function compile_learned_block( string $language ): string {
        $lang_style = $this->learned[ $language ] ?? reset( $this->learned ) ?: [];

        if ( empty( $lang_style ) || ! empty( $lang_style['error'] ) ) {
            return '';
        }

        $lines = [ 'LEARNED WRITING STYLE:' ];

        if ( ! empty( $lang_style['style_summary'] ) ) {
            $lines[] = '- Voice: ' . $lang_style['style_summary'];
        }
        if ( ! empty( $lang_style['tone'] ) ) {
            $lines[] = '- Tone: ' . $lang_style['tone'];
        }
        if ( ! empty( $lang_style['common_patterns'] ) && is_array( $lang_style['common_patterns'] ) ) {
            $lines[] = '- Content patterns: ' . implode( '; ', $lang_style['common_patterns'] );
        }
        if ( ! empty( $lang_style['signature_phrases'] ) && is_array( $lang_style['signature_phrases'] ) ) {
            $quoted = array_map( fn( $p ) => "\"{$p}\"", $lang_style['signature_phrases'] );
            $lines[] = '- Characteristic phrases: ' . implode( ', ', $quoted );
        }
        if ( ! empty( $lang_style['perspective'] ) ) {
            $lines[] = '- Perspective: ' . $lang_style['perspective'];
        }
        if ( ! empty( $lang_style['punctuation_habits'] ) ) {
            $lines[] = '- Punctuation: ' . $lang_style['punctuation_habits'];
        }

        return count( $lines ) > 1 ? implode( "\n", $lines ) : '';
    }

    /**
     * Compile tone/voice slider values into prompt text.
     */
    private function compile_style_block(): string {
        $sliders = [
            'formality'       => [ 'Casual', 'Formal' ],
            'enthusiasm'      => [ 'Neutral', 'Very enthusiastic' ],
            'complexity'      => [ 'Simple', 'Sophisticated' ],
            'sentence_length' => [ 'Short sentences', 'Long sentences' ],
        ];

        $lines = [];

        foreach ( $sliders as $key => $range ) {
            $value = $this->style[ $key ] ?? null;
            if ( null === $value ) {
                continue;
            }

            $value    = (int) $value;
            $label    = ucfirst( str_replace( '_', ' ', $key ) );
            $low      = $range[0];
            $high     = $range[1];
            $position = $this->describe_slider_position( $value, $low, $high );

            $lines[] = "- {$label}: {$position}";
        }

        if ( empty( $lines ) ) {
            return '';
        }

        array_unshift( $lines, 'WRITING STYLE:' );
        return implode( "\n", $lines );
    }

    /**
     * Describe a slider value (1-10) as a human-readable position.
     */
    private function describe_slider_position( int $value, string $low, string $high ): string {
        return match ( true ) {
            $value <= 2 => $low,
            $value <= 4 => "Leaning {$low}",
            $value <= 6 => "Balanced",
            $value <= 8 => "Leaning {$high}",
            default     => $high,
        };
    }

    /**
     * Compile additional style preferences (emoji, exclamation marks).
     */
    private function compile_patterns_block(): string {
        $lines = [];

        // Emoji usage.
        $emoji = $this->style['emoji_usage'] ?? '';
        if ( $emoji ) {
            $lines[] = '- Emoji usage: ' . $emoji;
        }

        // Exclamation marks.
        $exclamation = $this->style['exclamation_marks'] ?? '';
        if ( $exclamation ) {
            $lines[] = '- Exclamation marks: ' . $exclamation;
        }

        return implode( "\n", $lines );
    }

    /**
     * Compile per-post-type style override.
     */
    private function compile_post_type_override( string $post_type ): string {
        $overrides = $this->style['post_type_overrides'] ?? [];
        $override  = $overrides[ $post_type ] ?? null;

        if ( ! $override || ! is_array( $override ) ) {
            return '';
        }

        $modifier     = $override['style_modifier'] ?? 'default';
        $instructions = $override['instructions'] ?? '';

        if ( 'default' === $modifier && empty( $instructions ) ) {
            return '';
        }

        $lines = [ "POST TYPE NOTES ({$post_type}):" ];

        if ( 'default' !== $modifier ) {
            $lines[] = "- Style adjustment: {$modifier}";
        }
        if ( $instructions ) {
            $lines[] = "- Specific instructions: {$instructions}";
        }

        return implode( "\n", $lines );
    }
}
