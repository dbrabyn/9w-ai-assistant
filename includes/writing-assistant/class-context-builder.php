<?php

namespace NWAI\Writing_Assistant;

use NWAI\Site_Profile\Style_Guide;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Builds AI prompts from field context, style guide, and user guidance.
 */
class Context_Builder {

    private Field_Detector $detector;
    private Style_Guide $style_guide;

    public function __construct() {
        $this->detector    = new Field_Detector();
        $this->style_guide = new Style_Guide();
    }

    /**
     * Build the full prompt for an AI request.
     *
     * @param string $field_id      The field identifier (ACF key or native field name).
     * @param int    $post_id       The post being edited.
     * @param string $mode          Action mode: generate|improve|shorter|longer.
     * @param string $existing_text Current field content.
     * @param string $guidance      User's free-text guidance.
     * @param string $language      Target language code (fr, en).
     */
    public function build_prompt(
        string $field_id,
        int $post_id,
        string $mode = 'generate',
        string $existing_text = '',
        string $guidance = '',
        string $language = 'fr',
        array $row_context = [],
        array $repeater_siblings = []
    ): string {
        $parts = [];

        // 1. System preamble.
        $parts[] = 'You are a writing assistant for a website.';
        $parts[] = '';

        // 2. Style guide (site identity + writing style + content patterns + post type overrides + terminology).
        $style_block = $this->style_guide->compile( $post_id, $language );
        if ( $style_block ) {
            $parts[] = $style_block;
            $parts[] = '';
        }

        // 3. Field context.
        $parts[] = $this->build_field_context( $field_id, $post_id, $row_context, $repeater_siblings );
        $parts[] = '';

        // 4. Language.
        $language_name = $this->get_language_name( $language );
        $parts[] = "Target language: {$language_name} ({$language})";
        $parts[] = '';

        // 5. Existing content.
        if ( ! empty( $existing_text ) ) {
            $parts[] = 'Existing text in this field:';
            $parts[] = '"""';
            $parts[] = $existing_text;
            $parts[] = '"""';
            $parts[] = '';
        }

        // 6. User guidance.
        if ( ! empty( $guidance ) ) {
            $parts[] = 'User guidance: ' . $guidance;
            $parts[] = '';
        }

        // 7. Task instruction based on mode.
        $parts[] = $this->get_task_instruction( $mode, $language, ! empty( $row_context ) );

        return implode( "\n", $parts );
    }

    /**
     * Build field-level context block.
     */
    private function build_field_context( string $field_id, int $post_id, array $row_context = [], array $repeater_siblings = [] ): string {
        $field = $this->detector->get_field_context( $field_id );
        $lines = [ 'FIELD CONTEXT:' ];

        // Post info.
        $post_type = get_post_type( $post_id );
        $lines[] = '- Post type: ' . ( $post_type ?: 'post' );

        $post_title = get_the_title( $post_id );
        if ( $post_title ) {
            $lines[] = '- Post title: "' . $post_title . '"';
        }

        // Field info.
        if ( $field['field_label'] ) {
            $lines[] = '- Field: "' . $field['field_label'] . '" (' . $field['field_type'] . ')';
        }
        if ( $field['field_instructions'] ) {
            $lines[] = '- Field instructions: "' . $field['field_instructions'] . '"';
        }
        if ( $field['max_length'] ) {
            $lines[] = '- Maximum length: ' . $field['max_length'] . ' characters';
        }
        if ( $field['placeholder'] ) {
            $lines[] = '- Placeholder hint: "' . $field['placeholder'] . '"';
        }

        // Parent context.
        if ( $field['parent_label'] ) {
            $lines[] = '- Parent field: "' . $field['parent_label'] . '" (' . $field['parent_type'] . ')';
        }

        // Row context: sibling field values from the CURRENT repeater/group row.
        if ( ! empty( $row_context ) ) {
            $lines[] = '';
            $lines[] = 'CURRENT ROW (you are writing for THIS item):';
            foreach ( $row_context as $key => $value ) {
                $sibling_field = $this->detector->get_acf_field_object( $key );
                $label         = $sibling_field ? ( $sibling_field['label'] ?? $key ) : $key;
                $preview       = mb_strlen( $value ) > 200 ? mb_substr( $value, 0, 200 ) . '...' : $value;
                $lines[]       = '- ' . $label . ': "' . $preview . '"';
            }
        }

        // Other rows in the same repeater — for overlap avoidance.
        if ( ! empty( $repeater_siblings ) ) {
            $lines[] = '';
            $lines[] = 'OTHER ROWS IN THIS REPEATER (do NOT duplicate or overlap with their content):';
            foreach ( $repeater_siblings as $i => $row ) {
                $parts = [];
                foreach ( $row as $key => $value ) {
                    $sibling_field = $this->detector->get_acf_field_object( $key );
                    $label         = $sibling_field ? ( $sibling_field['label'] ?? $key ) : $key;
                    $parts[]       = $label . ': "' . $value . '"';
                }
                $lines[] = '- Row ' . ( $i + 1 ) . ': ' . implode( ' | ', $parts );
            }
        }

        // Other populated fields on the page.
        $page_context = $this->detector->get_populated_fields_summary( $post_id );
        if ( $page_context ) {
            $lines[] = '';
            $lines[] = 'OTHER FIELDS ON THIS PAGE:';
            $lines[] = $page_context;
        }

        return implode( "\n", $lines );
    }

    /**
     * Get the task instruction based on the requested mode.
     */
    private function get_task_instruction( string $mode, string $language, bool $has_row_context = false ): string {
        $language_name = $this->get_language_name( $language );

        $row_hint = $has_row_context
            ? 'Pay close attention to the OTHER FIELDS IN THIS ROW — they describe the specific item this field belongs to. Your output must be directly relevant to that item. '
            : '';

        return match ( $mode ) {
            'improve' => "Task: Improve the existing text. Keep the same meaning but make it more engaging and professional. " .
                         $row_hint .
                         "Write in the site's established voice and style. Write in {$language_name}. " .
                         "Respect the character limit if specified. Return ONLY the improved text, no explanations.",

            'shorter' => "Task: Rewrite the existing text to be significantly shorter while preserving the key message. " .
                         $row_hint .
                         "Write in {$language_name}. Return ONLY the shortened text, no explanations.",

            'longer'  => "Task: Expand the existing text with more detail and richness while keeping the same tone and topic. " .
                         $row_hint .
                         "Write in {$language_name}. Respect the character limit if specified. Return ONLY the expanded text, no explanations.",

            default   => "Task: Generate new text for this field based on the context and guidance provided. " .
                         $row_hint .
                         "Write in the site's established voice and style. Write in {$language_name}. " .
                         "Respect the character limit if specified. Return ONLY the generated text, no explanations.",
        };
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
