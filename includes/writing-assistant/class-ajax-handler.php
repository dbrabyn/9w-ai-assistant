<?php

namespace NWAI\Writing_Assistant;

use NWAI\AI_Router;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX handler for the writing assistant.
 * Handles text generation requests from the editor UI.
 */
class Ajax_Handler {

    public function __construct() {
        add_action( 'wp_ajax_9w_ai_generate', [ $this, 'handle_generate' ] );
    }

    /**
     * Handle the AI text generation AJAX request.
     */
    public function handle_generate(): void {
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
        $post_id       = absint( $_POST['post_id'] ?? 0 );
        $field_id      = sanitize_text_field( $_POST['field_id'] ?? '' );
        $existing_text = wp_kses_post( $_POST['existing_text'] ?? '' );
        $guidance      = sanitize_textarea_field( $_POST['guidance'] ?? '' );
        $language      = sanitize_text_field( $_POST['language'] ?? 'fr' );
        $mode          = sanitize_text_field( $_POST['mode'] ?? 'generate' );

        // Row context: sibling field values from the same repeater row (JSON).
        $row_context = [];
        if ( ! empty( $_POST['row_context'] ) ) {
            $decoded = json_decode( wp_unslash( $_POST['row_context'] ), true );
            if ( is_array( $decoded ) ) {
                foreach ( $decoded as $key => $value ) {
                    $row_context[ sanitize_text_field( $key ) ] = sanitize_textarea_field( $value );
                }
            }
        }

        // Repeater siblings: field values from OTHER rows in the same repeater (JSON array).
        $repeater_siblings = [];
        if ( ! empty( $_POST['repeater_siblings'] ) ) {
            $decoded = json_decode( wp_unslash( $_POST['repeater_siblings'] ), true );
            if ( is_array( $decoded ) ) {
                foreach ( $decoded as $row ) {
                    if ( ! is_array( $row ) ) {
                        continue;
                    }
                    $clean_row = [];
                    foreach ( $row as $key => $value ) {
                        $clean_row[ sanitize_text_field( $key ) ] = sanitize_textarea_field( $value );
                    }
                    $repeater_siblings[] = $clean_row;
                }
            }
        }

        if ( ! $post_id || ! $field_id ) {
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

        // Validate mode.
        $valid_modes = [ 'generate', 'improve', 'shorter', 'longer' ];
        if ( ! in_array( $mode, $valid_modes, true ) ) {
            $mode = 'generate';
        }

        // Validate language.
        $valid_languages = [ 'fr', 'en', 'de', 'es', 'it' ];
        if ( ! in_array( $language, $valid_languages, true ) ) {
            $language = 'fr';
        }

        // 5. Throttle: one request per user+post every 5 seconds.
        $throttle_key = '9w_ai_throttle_' . get_current_user_id() . '_' . $post_id;
        if ( get_transient( $throttle_key ) ) {
            wp_send_json_error( [
                'message' => __( 'Please wait a few seconds before generating again.', '9w-ai-assistant' ),
            ], 429 );
        }
        set_transient( $throttle_key, 1, 5 );

        // 6. Build prompt.
        $context_builder = new Context_Builder();
        $prompt = $context_builder->build_prompt(
            $field_id,
            $post_id,
            $mode,
            $existing_text,
            $guidance,
            $language,
            $row_context,
            $repeater_siblings
        );

        // 7. Get AI provider and generate.
        try {
            $router   = new AI_Router();
            $provider = $router->get_available_provider();
            $result   = $provider->generate_text( $prompt, [
                'max_tokens'  => $this->get_max_tokens_for_mode( $mode ),
                'temperature' => $this->get_temperature_for_mode( $mode ),
            ] );

            wp_send_json_success( [
                'text'        => $result['text'],
                'provider'    => $provider->get_id(),
                'tokens_used' => $result['tokens_used'],
                'language'    => $language,
                'mode'        => $mode,
            ] );

        } catch ( \RuntimeException $e ) {
            wp_send_json_error( [
                'message' => $e->getMessage(),
            ], 503 );
        }
    }

    /**
     * Determine max tokens based on generation mode.
     */
    private function get_max_tokens_for_mode( string $mode ): int {
        return match ( $mode ) {
            'shorter' => 512,
            'longer'  => 4096,
            default   => 2048,
        };
    }

    /**
     * Determine temperature based on generation mode.
     */
    private function get_temperature_for_mode( string $mode ): float {
        return match ( $mode ) {
            'improve' => 0.5,
            'shorter' => 0.3,
            'longer'  => 0.7,
            default   => 0.7,
        };
    }
}
