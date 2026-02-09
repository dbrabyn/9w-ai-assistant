<?php

namespace NWAI\Writing_Assistant;

use NWAI\AI_Router;
use NWAI\Site_Profile\Style_Guide;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX handler for bulk repeater field generation.
 * Generates AI content for all text-compatible subfields across multiple rows.
 */
class Bulk_Ajax_Handler {

    /** Maximum rows allowed per request. */
    private const MAX_ROWS = 50;

    /** Subfield types eligible for bulk generation. */
    private const SUPPORTED_TYPES = [ 'text', 'textarea', 'wysiwyg' ];

    public function __construct() {
        add_action( 'wp_ajax_9w_ai_bulk_generate', [ $this, 'handle_bulk_generate' ] );
    }

    /**
     * Handle the bulk repeater generation AJAX request.
     */
    public function handle_bulk_generate(): void {
        // 1. Verify nonce.
        if ( ! check_ajax_referer( '9w_ai_nonce', 'nonce', false ) ) {
            wp_send_json_error( [
                'message' => __( 'Security check failed. Please refresh the page.', '9w-ai-assistant' ),
            ], 403 );
        }

        // 2. Check capability.
        if ( ! \NWAI\Settings::user_can_use_ai() ) {
            wp_send_json_error( [
                'message' => __( 'You do not have permission to use this feature.', '9w-ai-assistant' ),
            ], 403 );
        }

        // 3. Parse and validate input.
        $post_id      = absint( $_POST['post_id'] ?? 0 );
        $repeater_key = sanitize_text_field( $_POST['repeater_key'] ?? '' );
        $row_count    = min( absint( $_POST['row_count'] ?? 0 ), self::MAX_ROWS );
        $guidance     = sanitize_textarea_field( $_POST['guidance'] ?? '' );
        $language     = sanitize_text_field( $_POST['language'] ?? 'fr' );

        if ( ! $post_id || ! $repeater_key || ! $row_count ) {
            wp_send_json_error( [
                'message' => __( 'Missing required parameters.', '9w-ai-assistant' ),
            ], 400 );
        }

        // 4. Check post-level permission.
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            wp_send_json_error( [
                'message' => __( 'You do not have permission to edit this post.', '9w-ai-assistant' ),
            ], 403 );
        }

        // Validate language.
        $valid_languages = [ 'fr', 'en', 'de', 'es', 'it' ];
        if ( ! in_array( $language, $valid_languages, true ) ) {
            $language = 'fr';
        }

        // 5. Throttle: one request per user+post every 10 seconds (bulk is heavier).
        $throttle_key = '9w_ai_throttle_' . get_current_user_id() . '_' . $post_id;
        if ( get_transient( $throttle_key ) ) {
            wp_send_json_error( [
                'message' => __( 'Please wait a few seconds before generating again.', '9w-ai-assistant' ),
            ], 429 );
        }
        set_transient( $throttle_key, 1, 10 );

        // 6. Discover subfield structure from ACF.
        if ( ! function_exists( 'acf_get_field' ) ) {
            wp_send_json_error( [
                'message' => __( 'ACF is required for bulk repeater generation.', '9w-ai-assistant' ),
            ], 400 );
        }

        $repeater_field = acf_get_field( $repeater_key );
        if ( ! $repeater_field || ( $repeater_field['type'] ?? '' ) !== 'repeater' ) {
            wp_send_json_error( [
                'message' => __( 'Invalid repeater field.', '9w-ai-assistant' ),
            ], 400 );
        }

        $subfields = $this->get_text_subfields( $repeater_field );
        if ( empty( $subfields ) ) {
            wp_send_json_error( [
                'message' => __( 'This repeater has no text-compatible subfields.', '9w-ai-assistant' ),
            ], 400 );
        }

        // 7. Build prompt and generate.
        $prompt = $this->build_bulk_prompt(
            $repeater_field,
            $subfields,
            $post_id,
            $row_count,
            $guidance,
            $language
        );

        try {
            $router   = new AI_Router();
            $provider = $router->get_available_provider();
            $result   = $provider->generate_text( $prompt, [
                'max_tokens'  => $this->get_max_tokens( $row_count, count( $subfields ) ),
                'temperature' => 0.7,
            ] );

            $subfield_keys = array_column( $subfields, 'key' );
            $rows = $this->parse_bulk_response( $result['text'], $subfield_keys );

            wp_send_json_success( [
                'rows'        => $rows,
                'subfields'   => $subfields,
                'provider'    => $provider->get_id(),
                'tokens_used' => $result['tokens_used'],
                'language'    => $language,
            ] );

        } catch ( \RuntimeException $e ) {
            wp_send_json_error( [
                'message' => $e->getMessage(),
            ], 503 );
        }
    }

    /**
     * Extract text-compatible subfields from a repeater field.
     *
     * @return array<array{key: string, label: string, type: string}>
     */
    private function get_text_subfields( array $repeater_field ): array {
        $subfields = [];
        foreach ( $repeater_field['sub_fields'] ?? [] as $sub ) {
            $type = $sub['type'] ?? '';
            if ( in_array( $type, self::SUPPORTED_TYPES, true ) ) {
                $subfields[] = [
                    'key'   => $sub['key'] ?? '',
                    'label' => $sub['label'] ?? $sub['name'] ?? '',
                    'type'  => $type,
                ];
            }
        }
        return $subfields;
    }

    /**
     * Build the AI prompt for bulk repeater generation.
     */
    private function build_bulk_prompt(
        array $repeater_field,
        array $subfields,
        int $post_id,
        int $row_count,
        string $guidance,
        string $language
    ): string {
        $parts = [];

        // 1. System preamble.
        $parts[] = 'You are a writing assistant for a website.';
        $parts[] = '';

        // 2. Style guide.
        $style_guide = new Style_Guide();
        $style_block = $style_guide->compile( $post_id, $language );
        if ( $style_block ) {
            $parts[] = $style_block;
            $parts[] = '';
        }

        // 3. Context.
        $repeater_label = $repeater_field['label'] ?? 'Repeater';
        $parts[] = 'TASK CONTEXT:';
        $parts[] = '- Post type: ' . ( get_post_type( $post_id ) ?: 'post' );
        $post_title = get_the_title( $post_id );
        if ( $post_title ) {
            $parts[] = '- Post title: "' . $post_title . '"';
        }
        $parts[] = '- Repeater field: "' . $repeater_label . '"';
        $parts[] = '';

        // 4. Subfield descriptions with rich metadata.
        $parts[]        = 'SUBFIELDS (columns):';
        $subfield_keys  = [];
        foreach ( $subfields as $sf ) {
            $desc = '- "' . $sf['label'] . '" (' . $sf['type'] . ')';

            // Enrich with ACF field metadata.
            $field_obj = acf_get_field( $sf['key'] );
            if ( $field_obj ) {
                if ( ! empty( $field_obj['instructions'] ) ) {
                    $desc .= ' — ' . $field_obj['instructions'];
                }
                if ( ! empty( $field_obj['maxlength'] ) ) {
                    $desc .= ' [max ' . $field_obj['maxlength'] . ' chars]';
                }
                if ( ! empty( $field_obj['placeholder'] ) ) {
                    $desc .= ' [hint: "' . $field_obj['placeholder'] . '"]';
                }
            }
            $parts[]        = $desc;
            $subfield_keys[] = $sf['key'];
        }
        $parts[] = '';

        // 5. Language.
        $language_name = $this->get_language_name( $language );
        $parts[] = "Target language: {$language_name} ({$language})";
        $parts[] = '';

        // 6. User guidance.
        if ( ! empty( $guidance ) ) {
            $parts[] = 'User guidance: ' . $guidance;
            $parts[] = '';
        }

        // 7. Output format instruction.
        $example_parts = [];
        foreach ( $subfield_keys as $key ) {
            $example_parts[] = '"' . $key . '": "value here"';
        }
        $example_row = '{' . implode( ', ', $example_parts ) . '}';

        $parts[] = "Task: Generate content for exactly {$row_count} rows of the \"{$repeater_label}\" repeater field.";
        $parts[] = "Write in {$language_name}.";
        $parts[] = '';
        $parts[] = 'Return ONLY a valid JSON array with exactly ' . $row_count . ' objects.';
        $parts[] = 'Each object must have these exact keys: ' . implode( ', ', array_map( fn( $k ) => '"' . $k . '"', $subfield_keys ) );
        $parts[] = '';
        $parts[] = 'Example format (one row):';
        $parts[] = '[' . $example_row . ']';
        $parts[] = '';
        $parts[] = 'Do NOT include markdown code fences, explanations, or anything other than the JSON array.';
        $parts[] = 'For textarea/wysiwyg fields, you may include line breaks using \\n.';

        return implode( "\n", $parts );
    }

    /**
     * Parse the AI response as a JSON array of rows.
     *
     * @param string   $text          Raw AI response.
     * @param string[] $subfield_keys Expected subfield keys.
     * @return array<array<string, string>> Normalised rows.
     *
     * @throws \RuntimeException If the response cannot be parsed.
     */
    private function parse_bulk_response( string $text, array $subfield_keys ): array {
        // Strip markdown code fences if present.
        $text = preg_replace( '/^```(?:json)?\s*/m', '', $text );
        $text = preg_replace( '/\s*```$/m', '', $text );
        $text = trim( $text );

        $data = json_decode( $text, true );

        if ( ! is_array( $data ) ) {
            throw new \RuntimeException(
                __( 'AI returned invalid JSON. Please try again.', '9w-ai-assistant' )
            );
        }

        // Normalise: ensure each row has all expected keys.
        $rows = [];
        foreach ( $data as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $normalised = [];
            foreach ( $subfield_keys as $key ) {
                $normalised[ $key ] = isset( $row[ $key ] ) ? (string) $row[ $key ] : '';
            }
            $rows[] = $normalised;
        }

        if ( empty( $rows ) ) {
            throw new \RuntimeException(
                __( 'AI returned no usable rows. Please try again with different guidance.', '9w-ai-assistant' )
            );
        }

        return $rows;
    }

    /**
     * Calculate max tokens for the bulk request.
     */
    private function get_max_tokens( int $row_count, int $subfield_count ): int {
        $estimated = $row_count * $subfield_count * 150 + 200;
        return max( 1024, min( 8192, $estimated ) );
    }

    /**
     * Get human-readable language name from code.
     */
    private function get_language_name( string $code ): string {
        return match ( $code ) {
            'fr' => 'French',
            'en' => 'English',
            'de' => 'German',
            'es' => 'Spanish',
            'it' => 'Italian',
            default => $code,
        };
    }
}
