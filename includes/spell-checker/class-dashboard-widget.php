<?php

namespace NWAI\Spell_Checker;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Dashboard widget — displays spell check errors grouped by page.
 */
class Dashboard_Widget {

    public function __construct() {
        add_action( 'wp_dashboard_setup', [ $this, 'register_widget' ] );
        add_action( 'wp_ajax_9w_ai_spell_ignore', [ $this, 'handle_ignore' ] );
        add_action( 'wp_ajax_9w_ai_spell_ignore_all', [ $this, 'handle_ignore_all' ] );
        add_action( 'wp_ajax_9w_ai_spell_run_scan', [ $this, 'handle_run_scan' ] );
        add_action( 'wp_ajax_9w_ai_spell_cancel_scan', [ $this, 'handle_cancel_scan' ] );
        add_action( 'wp_ajax_9w_ai_spell_scan_status', [ $this, 'handle_scan_status' ] );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
        add_action( 'admin_bar_menu', [ $this, 'admin_bar_alert' ], 90 );
    }

    /**
     * Register the dashboard widget.
     */
    public function register_widget(): void {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        $settings = get_option( '9w_ai_spell_checker_settings', [] );
        if ( empty( $settings['enabled'] ?? true ) ) {
            return;
        }

        wp_add_dashboard_widget(
            '9w_ai_spelling_widget',
            __( 'Spelling & Grammar Errors', '9w-ai-assistant' ),
            [ $this, 'render_widget' ]
        );
    }

    /**
     * Enqueue widget assets on the dashboard and settings page.
     * CSS loads on all admin pages (for admin bar alert).
     */
    public function enqueue_assets( string $hook ): void {
        // CSS on every admin page (admin bar spelling alert needs it).
        wp_enqueue_style(
            'nwai-admin',
            NWAI_PLUGIN_URL . 'assets/css/admin.css',
            [],
            NWAI_VERSION
        );

        // JS + i18n only on dashboard and settings page.
        if ( ! in_array( $hook, [ 'index.php', 'toplevel_page_9w-ai-assistant' ], true ) ) {
            return;
        }

        wp_enqueue_script(
            'nwai-spell-checker',
            NWAI_PLUGIN_URL . 'assets/js/spell-checker.js',
            [ 'jquery' ],
            NWAI_VERSION,
            true
        );

        $scheduler   = new Scheduler();
        $total_pages = $scheduler->get_total_pages();

        wp_localize_script( 'nwai-spell-checker', 'nwaiSpell', [
            'nonce'      => wp_create_nonce( '9w_ai_spell_nonce' ),
            'totalPages' => $total_pages,
            'i18n'       => [
                'scanning'        => __( 'Scanning...', '9w-ai-assistant' ),
                'scanning_page'   => __( 'Scanning page %1$d of %2$d (%3$d%)', '9w-ai-assistant' ),
                'scan_started'    => __( 'Scan started...', '9w-ai-assistant' ),
                'scan_hint'       => __( 'Each page is checked by AI. You can leave this page — the scan continues in the background.', '9w-ai-assistant' ),
                'scan_paused'     => __( 'Scan paused — daily limit reached. Will resume automatically tomorrow.', '9w-ai-assistant' ),
                'scan_cancelled'  => __( 'Scan cancelled.', '9w-ai-assistant' ),
                'run_scan'        => __( 'Run Scan Now', '9w-ai-assistant' ),
                'cancel_scan'     => __( 'Cancel', '9w-ai-assistant' ),
                'no_errors'       => __( 'No spelling or grammar errors found', '9w-ai-assistant' ),
                'errors_found'    => __( '%1$d errors found across %2$d pages', '9w-ai-assistant' ),
                'error'           => __( 'An error occurred.', '9w-ai-assistant' ),
                'confirm_scan'    => __( 'Start a new spell check scan?', '9w-ai-assistant' ),
                /* translators: %d: number of pages */
                'confirm_scan_pages' => __( 'This will scan %d pages using AI. Up to 200 pages are checked per day — larger scans continue automatically over multiple days.', '9w-ai-assistant' ),
                'remove'          => __( 'Remove', '9w-ai-assistant' ),
                'confirm_clear'   => __( 'Remove all words from the dictionary?', '9w-ai-assistant' ),
                'clear_all'       => __( 'Clear all', '9w-ai-assistant' ),
                'no_words_yet'    => __( 'No custom dictionary words yet.', '9w-ai-assistant' ),
            ],
        ] );
    }

    /**
     * Render the widget content.
     */
    public function render_widget(): void {
        global $wpdb;
        $table = $wpdb->prefix . '9w_ai_spelling_errors';

        // Check if table exists.
        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) {
            echo '<p>' . esc_html__( 'Spell checker database table not found. Please deactivate and reactivate the plugin.', '9w-ai-assistant' ) . '</p>';
            return;
        }

        $scheduler = new Scheduler();
        $status    = $scheduler->get_scan_status();

        // Scan status header.
        $this->render_scan_header( $status );

        // Error summary.
        $error_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE status = 'open'"
        );
        $page_count = (int) $wpdb->get_var(
            "SELECT COUNT(DISTINCT post_id) FROM {$table} WHERE status = 'open'"
        );

        if ( 0 === $error_count ) {
            if ( ! empty( $status['last_complete'] ) ) {
                echo '<p>' . esc_html__( 'No spelling or grammar errors found.', '9w-ai-assistant' ) . '</p>';
            } else {
                echo '<p>' . esc_html__( 'No scan has been run yet. Click "Run Scan Now" to get started.', '9w-ai-assistant' ) . '</p>';
            }
            return;
        }

        printf(
            '<p class="nwai-spell-summary"><strong>%s</strong></p>',
            sprintf(
                /* translators: 1: error count, 2: page count */
                esc_html__( '%1$d errors found across %2$d pages', '9w-ai-assistant' ),
                $error_count,
                $page_count
            )
        );

        // Errors grouped by page (max 10 pages, max 5 errors per page).
        $pages = $wpdb->get_results(
            "SELECT post_id, page_title, COUNT(*) as error_count
             FROM {$table}
             WHERE status = 'open'
             GROUP BY post_id, page_title
             ORDER BY error_count DESC
             LIMIT 10"
        );

        echo '<div class="nwai-spell-errors">';

        foreach ( $pages as $page ) {
            $errors = $wpdb->get_results( $wpdb->prepare(
                "SELECT id, error_text, suggestion, error_type, context
                 FROM {$table}
                 WHERE post_id = %d AND status = 'open'
                 ORDER BY error_type, error_text
                 LIMIT 5",
                $page->post_id
            ) );

            $edit_url = admin_url( "post.php?post={$page->post_id}&action=edit" );

            printf(
                '<div class="nwai-spell-page">'
                . '<div class="nwai-spell-page-header">'
                . '<strong>%s</strong> <span class="nwai-spell-count">(%d)</span>'
                . '</div>',
                esc_html( $page->page_title ?: __( '(no title)', '9w-ai-assistant' ) ),
                (int) $page->error_count
            );

            echo '<ul class="nwai-spell-list">';

            foreach ( $errors as $error ) {
                $type_label = $this->get_type_label( $error->error_type );

                printf(
                    '<li class="nwai-spell-item" data-error-id="%d">'
                    . '<span class="nwai-spell-original">%s</span>'
                    . ' &rarr; '
                    . '<span class="nwai-spell-suggestion">%s</span> '
                    . '<span class="nwai-spell-type">[%s]</span>'
                    . '<span class="nwai-spell-actions">'
                    . '<a href="%s" class="nwai-spell-edit" title="%s">%s</a>'
                    . '<button type="button" class="nwai-spell-ignore" data-id="%d" title="%s">%s</button>'
                    . '<button type="button" class="nwai-spell-ignore-all" data-id="%d" data-word="%s" title="%s">%s</button>'
                    . '</span>'
                    . '</li>',
                    (int) $error->id,
                    esc_html( $error->error_text ),
                    esc_html( $error->suggestion ?: '?' ),
                    esc_html( $type_label ),
                    esc_url( $edit_url ),
                    esc_attr__( 'Edit post', '9w-ai-assistant' ),
                    esc_html__( 'Edit', '9w-ai-assistant' ),
                    (int) $error->id,
                    esc_attr__( 'Ignore this error', '9w-ai-assistant' ),
                    esc_html__( 'Ignore', '9w-ai-assistant' ),
                    (int) $error->id,
                    esc_attr( $error->error_text ),
                    esc_attr__( 'Ignore this word everywhere', '9w-ai-assistant' ),
                    esc_html__( 'Add to dictionary', '9w-ai-assistant' )
                );
            }

            echo '</ul>';

            if ( (int) $page->error_count > 5 ) {
                printf(
                    '<p class="nwai-spell-more"><a href="%s">%s</a></p>',
                    esc_url( $edit_url ),
                    sprintf(
                        /* translators: %d: remaining error count */
                        esc_html__( '... and %d more errors', '9w-ai-assistant' ),
                        (int) $page->error_count - 5
                    )
                );
            }

            echo '</div>';
        }

        echo '</div>';

        if ( count( $pages ) < $page_count ) {
            $settings_url = admin_url( 'admin.php?page=9w-ai-assistant&tab=spell-checker' );
            printf(
                '<p class="nwai-spell-view-all"><a href="%s">%s</a></p>',
                esc_url( $settings_url ),
                esc_html__( 'View all errors in settings', '9w-ai-assistant' )
            );
        }
    }

    /**
     * Render scan status header.
     */
    private function render_scan_header( array $status ): void {
        echo '<div class="nwai-spell-header">';

        if ( $status['in_progress'] && $status['paused'] ) {
            // Scan paused (daily limit hit).
            echo '<div class="nwai-spell-progress-wrap">';
            $pct = $status['total_urls'] > 0
                ? round( $status['current_offset'] / $status['total_urls'] * 100 )
                : 0;
            printf(
                '<span class="nwai-spell-status nwai-spell-paused">%s</span>',
                esc_html__( 'Scan paused — daily limit reached. Will resume automatically tomorrow.', '9w-ai-assistant' )
            );
            printf(
                '<div class="nwai-spell-progress-bar"><div class="nwai-spell-progress-fill" style="width:%d%%"></div></div>',
                $pct
            );
            echo '</div>';

            echo ' <button type="button" class="button nwai-spell-cancel-scan">'
                . esc_html__( 'Cancel', '9w-ai-assistant' )
                . '</button>';

        } elseif ( $status['in_progress'] ) {
            // Scan running.
            $pct     = $status['total_urls'] > 0
                ? round( $status['current_offset'] / $status['total_urls'] * 100 )
                : 0;
            $current = $status['current_offset'];
            $total   = $status['total_urls'];

            echo '<div class="nwai-spell-progress-wrap">';

            printf(
                '<span class="nwai-spell-status nwai-spell-scanning" data-offset="%d" data-total="%d">%s</span>',
                $current,
                $total,
                sprintf(
                    /* translators: 1: current page, 2: total pages, 3: percentage */
                    esc_html__( 'Scanning page %1$d of %2$d (%3$d%%)', '9w-ai-assistant' ),
                    $current,
                    $total,
                    $pct
                )
            );

            printf(
                '<div class="nwai-spell-progress-bar"><div class="nwai-spell-progress-fill" style="width:%d%%"></div></div>',
                $pct
            );

            echo '<span class="nwai-spell-hint">'
                . esc_html__( 'Each page is checked by AI. You can leave this page — the scan continues in the background.', '9w-ai-assistant' )
                . '</span>';

            echo '</div>';

            echo ' <button type="button" class="button nwai-spell-cancel-scan">'
                . esc_html__( 'Cancel', '9w-ai-assistant' )
                . '</button>';

        } else {
            // No scan running.
            $parts = [];
            if ( $status['last_complete'] ) {
                $parts[] = sprintf(
                    /* translators: %s: date */
                    __( 'Last scan: %s', '9w-ai-assistant' ),
                    wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $status['last_complete'] ) )
                );
            }
            if ( $status['pages_scanned'] > 0 ) {
                $parts[] = sprintf(
                    /* translators: %d: page count */
                    __( '%d pages scanned', '9w-ai-assistant' ),
                    $status['pages_scanned']
                );
            }
            if ( $status['next_scheduled'] ) {
                $parts[] = sprintf(
                    /* translators: %s: date */
                    __( 'Next: %s', '9w-ai-assistant' ),
                    wp_date( get_option( 'date_format' ), $status['next_scheduled'] )
                );
            }
            if ( ! empty( $parts ) ) {
                echo '<span class="nwai-spell-status">' . esc_html( implode( '  &bull;  ', $parts ) ) . '</span>';
            }

            echo ' <button type="button" class="button nwai-spell-run-scan">'
                . esc_html__( 'Run Scan Now', '9w-ai-assistant' )
                . '</button>';
        }

        echo '</div>';
    }

    /**
     * AJAX: ignore a single error.
     */
    public function handle_ignore(): void {
        $this->verify_ajax();

        $error_id = (int) ( $_POST['error_id'] ?? 0 );
        if ( ! $error_id ) {
            wp_send_json_error( [ 'message' => __( 'Missing error ID.', '9w-ai-assistant' ) ] );
        }

        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . '9w_ai_spelling_errors',
            [ 'status' => 'ignored' ],
            [ 'id' => $error_id ],
            [ '%s' ],
            [ '%d' ]
        );

        wp_send_json_success();
    }

    /**
     * AJAX: ignore everywhere (add to custom dictionary).
     */
    public function handle_ignore_all(): void {
        $this->verify_ajax();

        $error_id = (int) ( $_POST['error_id'] ?? 0 );
        $word     = sanitize_text_field( $_POST['word'] ?? '' );

        if ( empty( $word ) ) {
            wp_send_json_error( [ 'message' => __( 'Missing word.', '9w-ai-assistant' ) ] );
        }

        // Add to custom dictionary.
        $dictionary = get_option( '9w_ai_custom_dictionary', [] );
        $dictionary[ $word ] = 'all';
        update_option( '9w_ai_custom_dictionary', $dictionary );

        // Mark all matching open errors as ignored.
        global $wpdb;
        $table = $wpdb->prefix . '9w_ai_spelling_errors';
        $wpdb->query( $wpdb->prepare(
            "UPDATE {$table} SET status = 'ignored' WHERE error_text = %s AND status = 'open'",
            $word
        ) );

        wp_send_json_success();
    }

    /**
     * AJAX: trigger a manual scan.
     */
    public function handle_run_scan(): void {
        $this->verify_ajax( 'manage_options' );

        $scheduler = new Scheduler();
        $scheduler->start_scan( true );

        wp_send_json_success( [ 'message' => __( 'Scan started.', '9w-ai-assistant' ) ] );
    }

    /**
     * AJAX: cancel a running scan.
     */
    public function handle_cancel_scan(): void {
        $this->verify_ajax( 'manage_options' );

        $scheduler = new Scheduler();
        $scheduler->cancel_scan();

        wp_send_json_success( [ 'message' => __( 'Scan cancelled.', '9w-ai-assistant' ) ] );
    }

    /**
     * AJAX: get current scan status.
     * Also kicks the next batch if it's overdue (works around WP Cron
     * not firing on low-traffic / local dev sites).
     */
    public function handle_scan_status(): void {
        $this->verify_ajax();

        $scheduler = new Scheduler();
        $scheduler->maybe_run_next_batch();

        wp_send_json_success( $scheduler->get_scan_status() );
    }

    /**
     * Verify AJAX request (nonce + capability).
     */
    private function verify_ajax( string $capability = 'edit_posts' ): void {
        if ( ! check_ajax_referer( '9w_ai_spell_nonce', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', '9w-ai-assistant' ) ], 403 );
        }
        if ( ! current_user_can( $capability ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', '9w-ai-assistant' ) ], 403 );
        }
    }

    /**
     * Admin bar alert when spelling errors exist.
     */
    public function admin_bar_alert( \WP_Admin_Bar $wp_admin_bar ): void {
        if ( ! current_user_can( 'edit_posts' ) || ! is_admin() ) {
            return;
        }

        $settings = get_option( '9w_ai_spell_checker_settings', [] );
        if ( empty( $settings['enabled'] ?? true ) ) {
            return;
        }

        global $wpdb;
        $table = $wpdb->prefix . '9w_ai_spelling_errors';

        if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) {
            return;
        }

        $count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table} WHERE status = 'open'"
        );

        if ( 0 === $count ) {
            return;
        }

        $wp_admin_bar->add_node( [
            'id'    => '9w-ai-spelling',
            'title' => sprintf(
                '<span class="ab-icon dashicons dashicons-editor-spellcheck"></span><span class="ab-label">%s</span>',
                sprintf(
                    /* translators: %d: number of spelling errors */
                    _n( '%d spelling error', '%d spelling errors', $count, '9w-ai-assistant' ),
                    $count
                )
            ),
            'href'  => admin_url( 'index.php#9w_ai_spelling_widget' ),
            'meta'  => [
                'class' => 'nwai-adminbar-spelling',
            ],
        ] );
    }

    /**
     * Get human-readable error type label.
     */
    private function get_type_label( string $type ): string {
        return match ( $type ) {
            'grammar'      => __( 'grammar', '9w-ai-assistant' ),
            'punctuation'  => __( 'punctuation', '9w-ai-assistant' ),
            default        => __( 'spelling', '9w-ai-assistant' ),
        };
    }
}
