<?php

namespace NWAI;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Core plugin singleton — initializes all components.
 */
class Plugin {

    private static ?Plugin $instance = null;

    public static function get_instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks(): void {
        // Activation / deactivation.
        register_activation_hook( NWAI_PLUGIN_FILE, [ $this, 'activate' ] );
        register_deactivation_hook( NWAI_PLUGIN_FILE, [ $this, 'deactivate' ] );

        // Load text domain.
        add_action( 'init', [ $this, 'load_textdomain' ] );

        // Admin-only initialisation.
        if ( is_admin() ) {
            $this->init_admin();
        } elseif ( wp_doing_cron() ) {
            $this->init_cron();
        }
    }

    /**
     * Initialise admin-only components.
     */
    private function init_admin(): void {
        // Settings page.
        new Settings();

        // Writing assistant AJAX handlers.
        new Writing_Assistant\Ajax_Handler();
        new Writing_Assistant\Bulk_Ajax_Handler();

        // Spell checker components.
        new Spell_Checker\Dashboard_Widget();
        new Spell_Checker\Post_Save_Handler();
        $scheduler = new Spell_Checker\Scheduler();
        $scheduler->schedule();

        // Style analysis AJAX handler.
        add_action( 'wp_ajax_9w_ai_analyze_style', [ $this, 'handle_analyze_style' ] );

        // Test API key AJAX handler.
        add_action( 'wp_ajax_9w_ai_test_key', [ $this, 'handle_test_key' ] );

        // Enqueue admin assets on post edit screens.
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );

        // Onboarding notice.
        add_action( 'admin_notices', [ $this, 'maybe_show_onboarding_notice' ] );
        add_action( 'wp_ajax_9w_ai_dismiss_onboarding', [ $this, 'handle_dismiss_onboarding' ] );
    }

    /**
     * Initialise only the components needed during WP Cron execution
     * (batch scanning + single-post spell checks).
     */
    private function init_cron(): void {
        new Spell_Checker\Post_Save_Handler();
        new Spell_Checker\Scheduler();
    }

    /**
     * Enqueue CSS/JS on post edit screens only.
     */
    public function enqueue_admin_assets( string $hook ): void {
        // Load on post.php (edit) and post-new.php (new post) screens.
        if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
            return;
        }

        // Only load for users with an allowed role.
        if ( ! Settings::user_can_use_ai() ) {
            return;
        }

        wp_enqueue_style(
            '9w-ai-admin',
            NWAI_PLUGIN_URL . 'assets/css/admin.css',
            [],
            NWAI_VERSION
        );

        wp_enqueue_script(
            '9w-ai-writing-assistant',
            NWAI_PLUGIN_URL . 'assets/js/writing-assistant.js',
            [ 'jquery' ],
            NWAI_VERSION,
            true
        );

        wp_localize_script( '9w-ai-writing-assistant', 'nwaiData', [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'nonce'     => wp_create_nonce( '9w_ai_nonce' ),
            'postId'    => get_the_ID(),
            'languages' => $this->get_available_languages(),
            'i18n'      => [
                'aiAssistant'  => __( 'AI Assistant', '9w-ai-assistant' ),
                'generate'     => __( 'Generate', '9w-ai-assistant' ),
                'improve'      => __( 'Improve', '9w-ai-assistant' ),
                'retry'        => __( 'Retry', '9w-ai-assistant' ),
                'accept'       => __( 'Accept', '9w-ai-assistant' ),
                'clear'        => __( 'Clear', '9w-ai-assistant' ),
                'edit'         => __( 'Edit', '9w-ai-assistant' ),
                'shorter'      => __( 'Shorter', '9w-ai-assistant' ),
                'longer'       => __( 'Longer', '9w-ai-assistant' ),
                'guidance'     => __( 'Guidance...', '9w-ai-assistant' ),
                'generating'   => __( 'Generating...', '9w-ai-assistant' ),
                'error'        => __( 'An error occurred. Please try again.', '9w-ai-assistant' ),
                'noProvider'   => __( 'No AI provider available. Check your settings.', '9w-ai-assistant' ),
                'needsContent' => __( 'This field needs content before it can be improved.', '9w-ai-assistant' ),
                'timeout'      => __( 'Request timed out. Please try again.', '9w-ai-assistant' ),
                'networkError' => __( 'Network error. Check your connection and try again.', '9w-ai-assistant' ),
                'suggestion'           => __( 'Suggestion:', '9w-ai-assistant' ),
                'bulkFillRows'         => __( 'AI Fill Rows', '9w-ai-assistant' ),
                'bulkNoRows'           => __( 'Add rows first, then fill with AI.', '9w-ai-assistant' ),
                'bulkGuidanceLabel'    => __( 'Describe what content to generate', '9w-ai-assistant' ),
                'bulkGuidancePlaceholder' => __( 'e.g. 7 gym equipment items with name, short description and price', '9w-ai-assistant' ),
                'bulkGenerate'         => __( 'Generate All', '9w-ai-assistant' ),
                'bulkGenerating'       => __( 'Generating content for all rows', '9w-ai-assistant' ),
                'bulkPreviewLabel'     => __( 'Preview:', '9w-ai-assistant' ),
                'bulkAcceptAll'        => __( 'Apply to All Rows', '9w-ai-assistant' ),
                'bulkRowsInfo'         => __( 'rows to fill', '9w-ai-assistant' ),
                'cancel'               => __( 'Cancel', '9w-ai-assistant' ),
                'tipsToggle'           => __( 'Prompting tips', '9w-ai-assistant' ),
                'tipSpecific'          => __( '<strong>Be specific</strong> — Describe the tone, audience, and length you want. "Professional 2-paragraph summary" beats "write something."', '9w-ai-assistant' ),
                'tipContext'           => __( '<strong>Give context</strong> — Mention what the content is for: blog post, product description, landing page, email…', '9w-ai-assistant' ),
                'tipTone'              => __( '<strong>Set the tone</strong> — Use words like "casual," "formal," "friendly," "persuasive," or "technical."', '9w-ai-assistant' ),
                'tipFormat'            => __( '<strong>Request a structure</strong> — Ask for short sentences, key points, a question-and-answer format, or a specific layout.', '9w-ai-assistant' ),
                'tipIterate'           => __( '<strong>Iterate</strong> — Not quite right? Accept the suggestion, tweak your guidance, then hit Improve to refine it further.', '9w-ai-assistant' ),
                'tipExamplesLabel'     => __( 'Examples:', '9w-ai-assistant' ),
                'tipExample1'          => __( '"Friendly 3-sentence product description for parents of toddlers"', '9w-ai-assistant' ),
                'tipExample2'          => __( '"Professional blog intro about sustainable architecture, max 100 words"', '9w-ai-assistant' ),
                'tipExample3'          => __( '"Casual bulleted list of 5 benefits of our loyalty program"', '9w-ai-assistant' ),
            ],
        ] );
    }

    /**
     * Plugin activation — run setup tasks.
     */
    public function activate(): void {
        // Set default options if not present.
        if ( false === get_option( '9w_ai_site_profile' ) ) {
            update_option( '9w_ai_site_profile', [] );
        }
        if ( false === get_option( '9w_ai_style_settings' ) ) {
            update_option( '9w_ai_style_settings', [] );
        }
        if ( false === get_option( '9w_ai_provider_settings' ) ) {
            update_option( '9w_ai_provider_settings', [
                'enabled'  => [ 'mock' ],
                'priority' => [ 'mock', 'groq', 'gemini', 'mistral', 'deepseek', 'openai', 'anthropic', 'openrouter' ],
                'keys'     => [],
            ] );
        }

        if ( false === get_option( '9w_ai_spell_checker_settings' ) ) {
            update_option( '9w_ai_spell_checker_settings', [
                'scan_frequency' => 'weekly',
                'post_types'     => [],
                'ignored_urls'   => [],
            ] );
        }

        // Create spell checker database table.
        $this->create_spell_checker_table();

        flush_rewrite_rules();
    }

    /**
     * Handle the style analysis AJAX request.
     */
    public function handle_analyze_style(): void {
        if ( ! check_ajax_referer( '9w_ai_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', '9w-ai-assistant' ) ], 403 );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', '9w-ai-assistant' ) ], 403 );
        }

        try {
            $analyzer = new Site_Profile\Style_Analyzer();
            $results  = $analyzer->analyze();

            $analyzed_at = get_option( '9w_ai_style_analyzed_at', '' );

            wp_send_json_success( [
                'results'     => $results,
                'analyzed_at' => $analyzed_at,
            ] );
        } catch ( \RuntimeException $e ) {
            wp_send_json_error( [ 'message' => $e->getMessage() ], 503 );
        }
    }

    /**
     * AJAX: test a provider's API key with a minimal request.
     */
    public function handle_test_key(): void {
        if ( ! check_ajax_referer( '9w_ai_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', '9w-ai-assistant' ) ], 403 );
        }

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', '9w-ai-assistant' ) ], 403 );
        }

        $provider_id = sanitize_text_field( $_POST['provider_id'] ?? '' );
        if ( empty( $provider_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Missing provider ID.', '9w-ai-assistant' ) ], 400 );
        }

        $router   = new AI_Router();
        $provider = $router->get_provider( $provider_id );

        if ( ! $provider ) {
            wp_send_json_error( [ 'message' => __( 'Unknown provider.', '9w-ai-assistant' ) ], 400 );
        }

        // Use the key from the form field if provided (allows testing before saving).
        $raw_key = sanitize_text_field( $_POST['api_key'] ?? '' );
        if ( '' !== $raw_key ) {
            $provider->set_temp_api_key( $raw_key );
        }

        $result = $provider->test_connection();
        if ( $result['success'] ) {
            wp_send_json_success( [ 'message' => $result['message'] ] );
        } else {
            wp_send_json_error( [ 'message' => $result['message'] ] );
        }
    }

    /**
     * Create the spelling errors database table.
     */
    private function create_spell_checker_table(): void {
        global $wpdb;
        $table   = $wpdb->prefix . '9w_ai_spelling_errors';
        $charset = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id             BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id        BIGINT(20) UNSIGNED DEFAULT NULL,
            url            VARCHAR(500) NOT NULL,
            page_title     VARCHAR(255) DEFAULT NULL,
            error_text     VARCHAR(255) NOT NULL,
            suggestion     VARCHAR(255) DEFAULT NULL,
            error_type     VARCHAR(20) DEFAULT 'spelling',
            context        TEXT DEFAULT NULL,
            language       VARCHAR(10) DEFAULT 'en',
            status         VARCHAR(20) DEFAULT 'open',
            scan_date      DATETIME NOT NULL,
            created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_post_id (post_id),
            KEY idx_status (status),
            KEY idx_scan_date (scan_date)
        ) {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Show an onboarding notice if the site profile is empty.
     */
    public function maybe_show_onboarding_notice(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
					return;
			}

			// Already dismissed by this user?
			if ( get_user_meta( get_current_user_id(), '9w_ai_onboarding_dismissed', true ) ) {
					return;
			}

			// Check if site profile has meaningful data filled in.
			$profile = get_option( '9w_ai_site_profile', [] );
			$filled  = 0;
			foreach ( [ 'description', 'site_type', 'industry', 'audience_description', 'audience_expertise' ] as $key ) {
					if ( ! empty( $profile[ $key ] ) ) {
							++$filled;
					}
			}

			// If 3+ key fields are filled, don't nag.
			if ( $filled >= 3 ) {
					return;
			}

			$settings_url = admin_url( 'admin.php?page=9w-ai-assistant&tab=site-profile' );
		?>
			<div class="notice notice-warning nwai-onboarding-notice" id="nwai-onboarding">
				<p>
					<strong>9W AI Writing Assistant</strong>
					<?php esc_html_e( 'Complete your Site Profile so the AI can match your brand voice.', '9w-ai-assistant' ); ?>
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Set up now', '9w-ai-assistant' ); ?> &rarr;</a>
					<button type="button" class="nwai-dismiss-onboarding" aria-label="<?php esc_attr_e( 'Dismiss', '9w-ai-assistant' ); ?>">&times;</button>
				</p>
			</div>
			<script>
				document.querySelector('.nwai-dismiss-onboarding')?.addEventListener('click', function() {
					var notice = document.getElementById('nwai-onboarding');
					if (notice) notice.style.display = 'none';
					var xhr = new XMLHttpRequest();
					xhr.open('POST', ajaxurl);
					xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
					xhr.send('action=9w_ai_dismiss_onboarding&nonce=<?php echo esc_js( wp_create_nonce( '9w_ai_dismiss_onboarding' ) ); ?>');
				});
			</script>
		<?php
    }

    /**
     * AJAX: dismiss onboarding notice.
     */
    public function handle_dismiss_onboarding(): void {
        if ( ! check_ajax_referer( '9w_ai_dismiss_onboarding', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', '9w-ai-assistant' ) ], 403 );
        }
        if ( ! Settings::user_can_use_ai() ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', '9w-ai-assistant' ) ], 403 );
        }
        update_user_meta( get_current_user_id(), '9w_ai_onboarding_dismissed', 1 );
        wp_send_json_success();
    }

    /**
     * Plugin deactivation — clean up scheduled events.
     */
    public function deactivate(): void {
        wp_clear_scheduled_hook( '9w_ai_spellcheck_cron' );
    }

    /**
     * Get available languages for the writing assistant.
     * Returns Polylang languages if active, otherwise just the site default.
     *
     * @return array<string, string> Map of language code => uppercase label.
     */
    private function get_available_languages(): array {
        $languages = [];

        // Polylang integration.
        if ( function_exists( 'pll_languages_list' ) ) {
            $pll_langs = pll_languages_list( [ 'fields' => 'slug' ] );
            foreach ( $pll_langs as $slug ) {
                $languages[ $slug ] = strtoupper( $slug );
            }
        }

        // WPML integration.
        if ( empty( $languages ) && function_exists( 'icl_get_languages' ) ) {
            $wpml_langs = icl_get_languages( 'skip_missing=0' );
            foreach ( $wpml_langs as $lang ) {
                $code = $lang['language_code'] ?? '';
                if ( $code ) {
                    $languages[ $code ] = strtoupper( $code );
                }
            }
        }

        // Fallback: site locale.
        if ( empty( $languages ) ) {
            $locale = get_locale();
            $code   = substr( $locale, 0, 2 );
            $languages[ $code ] = strtoupper( $code );
        }

        return $languages;
    }

    /**
     * Load plugin translations.
     */
    public function load_textdomain(): void {
        load_plugin_textdomain(
            '9w-ai-assistant',
            false,
            dirname( NWAI_PLUGIN_BASENAME ) . '/languages'
        );
    }
}
