<?php

namespace NWAI;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Settings page — tabbed admin interface.
 */
class Settings {

    private const PAGE_SLUG    = '9w-ai-assistant';
    private const OPTION_GROUP = '9w_ai_settings';

    /** All available provider definitions. */
    private const PROVIDERS = [
        'mock'       => [ 'label' => 'Mock (Development)', 'description' => 'Returns placeholder text for testing — no API key needed.' ],
        'gemini'     => [ 'label' => 'Google Gemini',       'description' => 'Free API key — 15 requests/min, 1 500/day.' ],
        'groq'       => [ 'label' => 'Groq',               'description' => 'Free API key — 30 requests/min, 6 000/day.' ],
        'mistral'    => [ 'label' => 'Mistral AI',         'description' => 'Free API key — 30 requests/min, 2 000/day.' ],
        'deepseek'   => [ 'label' => 'DeepSeek',           'description' => 'Very cheap API — great writing quality.' ],
        'openai'     => [ 'label' => 'OpenAI',             'description' => 'Paid API key required.' ],
        'anthropic'  => [ 'label' => 'Anthropic Claude',   'description' => 'Paid API key required.' ],
        'openrouter' => [ 'label' => 'OpenRouter',         'description' => 'Access 200+ models via one API key.' ],
    ];

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'add_menu_page' ] );
        add_action( 'admin_init', [ $this, 'register_settings' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_settings_assets' ] );
    }

    /** Hook suffix returned by add_menu_page(). */
    private string $hook_suffix = '';

    /**
     * Register the top-level admin menu item.
     */
    public function add_menu_page(): void {
        $this->hook_suffix = \add_menu_page(
            __( '9W AI Assistant', '9w-ai-assistant' ),
            __( '9W AI Assistant', '9w-ai-assistant' ),
            'manage_options',
            self::PAGE_SLUG,
            [ $this, 'render_page' ],
            'dashicons-edit-large',
            26
        );
    }

    /**
     * Enqueue settings page styles.
     */
    public function enqueue_settings_assets( string $hook ): void {
        if ( $this->hook_suffix !== $hook ) {
            return;
        }

        wp_enqueue_style(
            '9w-ai-admin',
            NWAI_PLUGIN_URL . 'assets/css/admin.css',
            [],
            NWAI_VERSION
        );

        // Inline JS for range slider value display.
        wp_add_inline_script( 'jquery-core', "
            jQuery(function($){
                $('.nwai-range-slider').on('input',function(){
                    $(this).siblings('.nwai-slider-value').text(this.value+'/10');
                });

                // Live profile completion badge update.
                var fields = [
                    {sel:'#nwai-description', type:'value'},
                    {sel:'input[name=\"9w_ai_site_profile[site_type]\"]:checked', type:'radio'},
                    {sel:'#nwai-industry', type:'value'},
                    {sel:'#nwai-geo', type:'value'},
                    {sel:'#nwai-audience', type:'value'},
                    {sel:'input[name=\"9w_ai_site_profile[audience_expertise]\"]:checked', type:'radio'},
                    {sel:'input[name=\"9w_ai_site_profile[address_mode]\"]:checked', type:'radio'}
                ];
                function updateBadge(){
                    var filled = 0;
                    $.each(fields, function(i, f){
                        if(f.type==='radio'){ if($(f.sel).length) filled++; }
                        else { if($.trim($(f.sel).val())) filled++; }
                    });
                    var pct = Math.round((filled/fields.length)*100);
                    var badge = $('.nwai-completion-badge');
                    badge.text(pct+'%')
                        .removeClass('nwai-badge-low nwai-badge-mid nwai-badge-high')
                        .addClass(pct<40?'nwai-badge-low':pct<75?'nwai-badge-mid':'nwai-badge-high');
                }
                $('.nwai-settings').on('input change','textarea,input',updateBadge);
            });
        " );
    }

    /**
     * Register settings with the WP Settings API.
     */
    public function register_settings(): void {
        register_setting( self::OPTION_GROUP, '9w_ai_site_profile', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize_site_profile' ],
            'default'           => [],
        ] );

        register_setting( self::OPTION_GROUP, '9w_ai_provider_settings', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize_provider_settings' ],
            'default'           => [],
        ] );

        register_setting( self::OPTION_GROUP, '9w_ai_style_settings', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize_style_settings' ],
            'default'           => [],
        ] );

        register_setting( self::OPTION_GROUP, '9w_ai_spell_checker_settings', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize_spell_checker_settings' ],
            'default'           => [],
        ] );

        register_setting( self::OPTION_GROUP, '9w_ai_custom_dictionary', [
            'type'              => 'array',
            'sanitize_callback' => [ $this, 'sanitize_custom_dictionary' ],
            'default'           => [],
        ] );
    }

    /**
     * Sanitize site profile data.
     */
    public function sanitize_site_profile( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $clean = [];

        $clean['description']          = sanitize_textarea_field( $input['description'] ?? '' );
        $valid_site_types = [ 'business', 'ecommerce', 'blog', 'portfolio', 'nonprofit', 'other' ];
        $clean['site_type']            = in_array( $input['site_type'] ?? '', $valid_site_types, true )
            ? $input['site_type']
            : '';
        $clean['site_type_other']      = sanitize_text_field( $input['site_type_other'] ?? '' );
        $clean['industry']             = sanitize_text_field( $input['industry'] ?? '' );
        $clean['geographic_focus']     = sanitize_text_field( $input['geographic_focus'] ?? '' );
        $clean['audience_description'] = sanitize_textarea_field( $input['audience_description'] ?? '' );
        $clean['audience_expertise']   = in_array( $input['audience_expertise'] ?? '', [ 'beginner', 'knowledgeable', 'expert' ], true )
            ? $input['audience_expertise']
            : 'knowledgeable';
        $clean['address_mode']         = in_array( $input['address_mode'] ?? '', [ 'formal', 'informal', 'third_person' ], true )
            ? $input['address_mode']
            : 'formal';

        // Domain terms — one per line.
        $clean['domain_terms'] = array_values( array_filter(
            array_map( 'sanitize_text_field', explode( "\n", $input['domain_terms_raw'] ?? '' ) )
        ) );

        // Terms to avoid — one per line.
        $clean['avoid_terms'] = array_values( array_filter(
            array_map( 'sanitize_text_field', explode( "\n", $input['avoid_terms_raw'] ?? '' ) )
        ) );

        return $clean;
    }

    /**
     * Sanitize provider settings.
     */
    public function sanitize_provider_settings( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $existing = get_option( '9w_ai_provider_settings', [] );
        $clean    = [];

        // Enabled providers.
        $clean['enabled'] = array_values( array_filter(
            array_map( 'sanitize_text_field', (array) ( $input['enabled'] ?? [] ) ),
            fn( $id ) => array_key_exists( $id, self::PROVIDERS )
        ) );

        // Priority order.
        $clean['priority'] = array_values( array_filter(
            array_map( 'sanitize_text_field', (array) ( $input['priority'] ?? [] ) ),
            fn( $id ) => array_key_exists( $id, self::PROVIDERS )
        ) );
        // Ensure all providers are in the priority list.
        foreach ( array_keys( self::PROVIDERS ) as $id ) {
            if ( ! in_array( $id, $clean['priority'], true ) ) {
                $clean['priority'][] = $id;
            }
        }

        // API keys — encrypt non-empty keys, preserve existing encrypted keys.
        $clean['keys'] = $existing['keys'] ?? [];
        foreach ( array_keys( self::PROVIDERS ) as $provider_id ) {
            $key_value = $input['keys'][ $provider_id ] ?? '';
            if ( '' !== $key_value && '••••••••' !== $key_value ) {
                $clean['keys'][ $provider_id ] = self::encrypt_key( $key_value );
            }
            // If empty string submitted, remove the key.
            if ( '' === $key_value && isset( $input['keys'][ $provider_id ] ) ) {
                unset( $clean['keys'][ $provider_id ] );
            }
        }

        // OpenRouter model selection.
        $clean['openrouter_model'] = sanitize_text_field( $input['openrouter_model'] ?? '' );

        return $clean;
    }

    /**
     * Sanitize writing style settings.
     */
    public function sanitize_style_settings( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $clean = [];

        // Tone sliders (1-10).
        foreach ( [ 'formality', 'enthusiasm', 'complexity', 'sentence_length' ] as $slider ) {
            $val = (int) ( $input[ $slider ] ?? 5 );
            $clean[ $slider ] = max( 1, min( 10, $val ) );
        }

        // Emoji usage.
        $clean['emoji_usage'] = in_array( $input['emoji_usage'] ?? '', [ 'never', 'sparingly', 'freely' ], true )
            ? $input['emoji_usage']
            : 'sparingly';

        // Exclamation marks.
        $clean['exclamation_marks'] = in_array( $input['exclamation_marks'] ?? '', [ 'yes', 'rarely', 'never' ], true )
            ? $input['exclamation_marks']
            : 'yes';

        // Style source.
        $clean['style_source'] = in_array( $input['style_source'] ?? '', [ 'settings', 'learned', 'blend' ], true )
            ? $input['style_source']
            : 'settings';

        // Per-post-type overrides.
        $clean['post_type_overrides'] = [];
        $raw_overrides = (array) ( $input['post_type_overrides'] ?? [] );
        foreach ( $raw_overrides as $post_type => $override ) {
            $pt = sanitize_key( $post_type );
            if ( ! $pt ) {
                continue;
            }
            $valid_modifiers = [ 'default', 'more_formal', 'more_casual', 'more_enthusiastic', 'more_concise' ];
            $clean['post_type_overrides'][ $pt ] = [
                'style_modifier' => in_array( $override['style_modifier'] ?? '', $valid_modifiers, true )
                    ? $override['style_modifier']
                    : 'default',
                'instructions'   => sanitize_textarea_field( $override['instructions'] ?? '' ),
            ];
        }

        return $clean;
    }

    /**
     * Sanitize spell checker settings.
     */
    public function sanitize_spell_checker_settings( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $clean = [];

        // Enable/disable.
        $clean['enabled'] = ! empty( $input['enabled'] );

        // Scan frequency.
        $valid_freq = [ 'daily', 'weekly', 'monthly', 'manual' ];
        $clean['scan_frequency'] = in_array( $input['scan_frequency'] ?? '', $valid_freq, true )
            ? $input['scan_frequency']
            : 'weekly';

        // Post types to scan.
        $clean['post_types'] = array_values( array_filter(
            array_map( 'sanitize_key', (array) ( $input['post_types'] ?? [] ) )
        ) );

        // Ignored URLs — one per line.
        $clean['ignored_urls'] = array_values( array_filter(
            array_map( 'sanitize_text_field', explode( "\n", $input['ignored_urls_raw'] ?? '' ) )
        ) );

        // Reschedule cron if frequency or enabled state changed.
        $existing = get_option( '9w_ai_spell_checker_settings', [] );
        $scheduler = new Spell_Checker\Scheduler();

        if ( ! $clean['enabled'] ) {
            // Disabled — clear all scheduled scans.
            $scheduler->reschedule( 'manual' );
        } elseif ( ( $existing['scan_frequency'] ?? 'weekly' ) !== $clean['scan_frequency']
                   || ( $existing['enabled'] ?? true ) !== $clean['enabled'] ) {
            $scheduler->reschedule( $clean['scan_frequency'] );
        }

        return $clean;
    }

    /**
     * Sanitize custom dictionary.
     */
    public function sanitize_custom_dictionary( mixed $input ): array {
        if ( ! is_array( $input ) ) {
            return [];
        }

        $clean = [];
        foreach ( $input as $word => $lang ) {
            $w = sanitize_text_field( $word );
            $l = sanitize_text_field( $lang );
            if ( $w ) {
                $clean[ $w ] = $l ?: 'all';
            }
        }

        return $clean;
    }

    /**
     * Get public post types for the style overrides section.
     *
     * @return array<string, string> slug => label
     */
    public static function get_public_post_types(): array {
        $types = get_post_types( [ 'public' => true ], 'objects' );
        $result = [];
        foreach ( $types as $slug => $obj ) {
            if ( 'attachment' === $slug ) {
                continue;
            }
            $result[ $slug ] = $obj->labels->singular_name ?? $obj->label;
        }
        return $result;
    }

    /**
     * Encrypt an API key for storage.
     */
    public static function encrypt_key( string $key ): string {
        $cipher = 'AES-256-CBC';
        $secret = wp_salt( 'auth' );
        $iv     = substr( wp_salt( 'secure_auth' ), 0, 16 );

        $encrypted = openssl_encrypt( $key, $cipher, $secret, 0, $iv );
        return $encrypted ?: '';
    }

    /**
     * Decrypt an API key.
     */
    public static function decrypt_key( string $encrypted ): string {
        if ( empty( $encrypted ) ) {
            return '';
        }

        $cipher = 'AES-256-CBC';
        $secret = wp_salt( 'auth' );
        $iv     = substr( wp_salt( 'secure_auth' ), 0, 16 );

        $decrypted = openssl_decrypt( $encrypted, $cipher, $secret, 0, $iv );
        return $decrypted ?: '';
    }

    /**
     * Get all provider definitions with translated labels.
     */
    public static function get_providers(): array {
        return [
            'mock'       => [
                'label'       => __( 'Mock (Development)', '9w-ai-assistant' ),
                'description' => __( 'Returns placeholder text for testing — no API key needed.', '9w-ai-assistant' ),
            ],
            'gemini'     => [
                'label'       => __( 'Google Gemini', '9w-ai-assistant' ),
                'description' => __( 'Free API key — 15 requests/min, 1 500/day.', '9w-ai-assistant' ),
            ],
            'groq'       => [
                'label'       => __( 'Groq', '9w-ai-assistant' ),
                'description' => __( 'Free API key — 30 requests/min, 6 000/day.', '9w-ai-assistant' ),
            ],
            'mistral'    => [
                'label'       => __( 'Mistral AI', '9w-ai-assistant' ),
                'description' => __( 'Free API key — 30 requests/min, 2 000/day.', '9w-ai-assistant' ),
            ],
            'deepseek'   => [
                'label'       => __( 'DeepSeek', '9w-ai-assistant' ),
                'description' => __( 'Very cheap API — great writing quality.', '9w-ai-assistant' ),
            ],
            'openai'     => [
                'label'       => __( 'OpenAI', '9w-ai-assistant' ),
                'description' => __( 'Paid API key required.', '9w-ai-assistant' ),
            ],
            'anthropic'  => [
                'label'       => __( 'Anthropic Claude', '9w-ai-assistant' ),
                'description' => __( 'Paid API key required.', '9w-ai-assistant' ),
            ],
            'openrouter' => [
                'label'       => __( 'OpenRouter', '9w-ai-assistant' ),
                'description' => __( 'Access 200+ models via one API key.', '9w-ai-assistant' ),
            ],
        ];
    }

    /**
     * Render the settings page.
     */
    public function render_page(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        include NWAI_PLUGIN_DIR . 'templates/admin/settings-page.php';
    }
}
