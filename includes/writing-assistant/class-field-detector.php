<?php

namespace NWAI\Writing_Assistant;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Detects field types and retrieves field metadata.
 * Handles both native WP fields and ACF fields.
 */
class Field_Detector {

    /** Native WP field identifiers. */
    private const NATIVE_FIELDS = [
        'post_title'   => 'Post Title',
        'post_content' => 'Post Content',
        'excerpt'      => 'Excerpt',
    ];

    /**
     * Check if a field ID refers to a native WP field.
     */
    public function is_native_field( string $field_id ): bool {
        return array_key_exists( $field_id, self::NATIVE_FIELDS );
    }

    /**
     * Get the label for a native WP field.
     */
    public function get_native_field_label( string $field_id ): string {
        return self::NATIVE_FIELDS[ $field_id ] ?? $field_id;
    }

    /**
     * Get ACF field object by field key.
     *
     * @return array|null ACF field object or null if not an ACF field.
     */
    public function get_acf_field_object( string $field_key ): ?array {
        if ( ! function_exists( 'acf_get_field' ) ) {
            return null;
        }

        $field = acf_get_field( $field_key );
        return is_array( $field ) ? $field : null;
    }

    /**
     * Get field context for prompt building.
     *
     * @return array{
     *     field_label: string,
     *     field_type: string,
     *     field_instructions: string,
     *     max_length: ?int,
     *     placeholder: string,
     *     parent_label: string,
     *     parent_type: string,
     *     sibling_fields: string[]
     * }
     */
    public function get_field_context( string $field_id ): array {
        $context = [
            'field_label'        => '',
            'field_type'         => 'text',
            'field_instructions' => '',
            'max_length'         => null,
            'placeholder'        => '',
            'parent_label'       => '',
            'parent_type'        => '',
            'sibling_fields'     => [],
        ];

        // Native WP field.
        if ( $this->is_native_field( $field_id ) ) {
            $context['field_label'] = $this->get_native_field_label( $field_id );
            $context['field_type']  = match ( $field_id ) {
                'post_title'   => 'text',
                'post_content' => 'wysiwyg',
                'excerpt'      => 'textarea',
                default        => 'text',
            };
            return $context;
        }

        // ACF field.
        $field = $this->get_acf_field_object( $field_id );
        if ( ! $field ) {
            return $context;
        }

        $context['field_label']        = $field['label'] ?? '';
        $context['field_type']         = $field['type'] ?? 'text';
        $context['field_instructions'] = $field['instructions'] ?? '';
        $context['max_length']         = ! empty( $field['maxlength'] ) ? (int) $field['maxlength'] : null;
        $context['placeholder']        = $field['placeholder'] ?? '';

        // Parent context for nested fields (repeater/group/flex).
        $parent = $this->get_parent_context( $field );
        if ( $parent ) {
            $context['parent_label']   = $parent['label'] ?? '';
            $context['parent_type']    = $parent['type'] ?? '';
            $context['sibling_fields'] = $parent['siblings'] ?? [];
        }

        return $context;
    }

    /**
     * Get parent field context for nested ACF fields.
     */
    private function get_parent_context( array $field ): ?array {
        if ( ! function_exists( 'acf_get_field' ) ) {
            return null;
        }

        $parent_id = $field['parent'] ?? 0;
        if ( ! $parent_id || ! is_numeric( $parent_id ) ) {
            return null;
        }

        $parent = acf_get_field( $parent_id );
        if ( ! $parent || ! in_array( $parent['type'] ?? '', [ 'repeater', 'group', 'flexible_content' ], true ) ) {
            return null;
        }

        // Collect sibling field labels.
        $siblings = [];
        $sub_fields = $parent['sub_fields'] ?? [];
        foreach ( $sub_fields as $sub ) {
            if ( ( $sub['key'] ?? '' ) !== ( $field['key'] ?? '' ) ) {
                $siblings[] = $sub['label'] ?? $sub['name'] ?? '';
            }
        }

        return [
            'label'    => $parent['label'] ?? '',
            'type'     => $parent['type'] ?? '',
            'siblings' => $siblings,
        ];
    }

    /**
     * Get a summary of all populated fields on a post (for page context).
     */
    public function get_populated_fields_summary( int $post_id ): string {
        $summary = [];
        $post    = get_post( $post_id );

        if ( ! $post ) {
            return '';
        }

        // Native fields.
        if ( ! empty( $post->post_title ) ) {
            $summary[] = 'Post Title: ' . $post->post_title;
        }

        // ACF fields (if available).
        if ( function_exists( 'get_fields' ) ) {
            $fields = get_fields( $post_id );
            if ( is_array( $fields ) ) {
                $this->extract_field_summary( $fields, $summary );
            }
        }

        return implode( "\n", array_slice( $summary, 0, 20 ) ); // Cap at 20 fields.
    }

    /**
     * Recursively extract text field summaries from ACF fields.
     */
    private function extract_field_summary( array $fields, array &$summary, int $depth = 0 ): void {
        if ( $depth > 2 ) {
            return;
        }

        foreach ( $fields as $key => $value ) {
            // Skip numeric keys — these are repeater/flexible-content rows.
            // Row-specific context is handled separately via row_context.
            if ( is_numeric( $key ) ) {
                continue;
            }

            if ( is_string( $value ) && mb_strlen( $value ) > 2 && mb_strlen( $value ) < 500 ) {
                $label = ucfirst( str_replace( '_', ' ', $key ) );
                $preview = mb_strlen( $value ) > 100 ? mb_substr( $value, 0, 100 ) . '...' : $value;
                $summary[] = $label . ': ' . $preview;
            } elseif ( is_array( $value ) ) {
                // For repeater/group fields, note the count instead of dumping contents.
                if ( isset( $value[0] ) && is_array( $value[0] ) ) {
                    $label = ucfirst( str_replace( '_', ' ', $key ) );
                    $summary[] = $label . ': ' . count( $value ) . ' items';
                } else {
                    $this->extract_field_summary( $value, $summary, $depth + 1 );
                }
            }
        }
    }
}
