<?php

namespace NWAI\Spell_Checker;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WP Cron scheduler for batch spell checking.
 * Processes pages in small batches with adaptive pacing to avoid
 * timeouts and preserve free-tier API rate limits.
 */
class Scheduler {

    public const CRON_HOOK        = '9w_ai_spellcheck_cron';
    private const BATCH_SIZE      = 5;
    private const DAILY_PAGE_CAP  = 200;

    public function __construct() {
        add_action( self::CRON_HOOK, [ $this, 'run_batch' ] );
        add_filter( 'cron_schedules', [ $this, 'add_schedules' ] );
    }

    /**
     * Register custom cron intervals.
     */
    public function add_schedules( array $schedules ): array {
        if ( ! isset( $schedules['monthly'] ) ) {
            $schedules['monthly'] = [
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => __( 'Once Monthly', '9w-ai-assistant' ),
            ];
        }
        return $schedules;
    }

    /**
     * Schedule the cron event based on settings.
     */
    public function schedule(): void {
        $settings  = get_option( '9w_ai_spell_checker_settings', [] );
        $frequency = $settings['scan_frequency'] ?? 'weekly';

        // Don't schedule if disabled or set to manual only.
        if ( empty( $settings['enabled'] ?? true ) || 'manual' === $frequency ) {
            wp_clear_scheduled_hook( self::CRON_HOOK );
            return;
        }

        // Already scheduled? Leave it alone.
        if ( wp_next_scheduled( self::CRON_HOOK ) ) {
            return;
        }

        wp_schedule_event( time(), $frequency, self::CRON_HOOK );
    }

    /**
     * Reschedule with a new frequency (called when settings change).
     */
    public function reschedule( string $frequency ): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );

        if ( 'manual' === $frequency ) {
            return;
        }

        wp_schedule_event( time(), $frequency, self::CRON_HOOK );
    }

    /**
     * Start a fresh scan from the beginning.
     *
     * @param bool $force When true, re-check all pages regardless of content hashes.
     */
    public function start_scan( bool $force = false ): void {
        update_option( '9w_ai_scan_offset', 0 );
        update_option( '9w_ai_scan_in_progress', true );
        update_option( '9w_ai_scan_paused', false );
        update_option( '9w_ai_scan_started_at', time() );
        update_option( '9w_ai_scan_force', $force );
        delete_transient( '9w_ai_scan_pages_today' );

        // Fire immediately (or schedule for right now).
        $this->run_batch();
    }

    /**
     * Cancel a running scan.
     */
    public function cancel_scan(): void {
        wp_clear_scheduled_hook( self::CRON_HOOK );
        update_option( '9w_ai_scan_in_progress', false );
        update_option( '9w_ai_scan_paused', false );
    }

    /**
     * Run a single batch of pages.
     */
    public function run_batch(): void {
        $settings = get_option( '9w_ai_spell_checker_settings', [] );

        // Bail if spell checker is disabled.
        if ( empty( $settings['enabled'] ?? true ) ) {
            $this->mark_scan_complete( 0 );
            return;
        }

        // Check daily page budget.
        $pages_today = (int) get_transient( '9w_ai_scan_pages_today' );
        if ( $pages_today >= self::DAILY_PAGE_CAP ) {
            $this->pause_scan();
            return;
        }

        $crawler  = new Crawler();
        $checker  = new Spell_Check();
        $urls     = $crawler->get_urls( $settings );

        if ( empty( $urls ) ) {
            $this->mark_scan_complete( 0 );
            return;
        }

        $offset = (int) get_option( '9w_ai_scan_offset', 0 );
        $batch  = array_slice( $urls, $offset, self::BATCH_SIZE );

        if ( empty( $batch ) ) {
            $this->mark_scan_complete( count( $urls ) );
            return;
        }

        $force_scan    = get_option( '9w_ai_scan_force', false );
        $checked_count = 0;

        foreach ( $batch as $page ) {
            // Skip unchanged pages unless this is a forced full rescan.
            if ( ! $force_scan ) {
                $post = get_post( $page['post_id'] );
                if ( $post ) {
                    $current_hash = Post_Save_Handler::compute_content_hash( $post );
                    $stored_hash  = get_post_meta( $page['post_id'], '_9w_ai_content_hash', true );
                    if ( $stored_hash === $current_hash ) {
                        continue;
                    }
                }
            }

            $text = $crawler->fetch_text( $page['url'] );
            if ( empty( $text ) ) {
                continue;
            }

            $language = $this->detect_page_language( $page['post_id'] );
            $errors   = $checker->check( $text, $language );

            $this->store_results( $page, $errors, $language );
            ++$checked_count;

            // Store content hash after successful check.
            $post = $post ?? get_post( $page['post_id'] );
            if ( $post ) {
                update_post_meta(
                    $page['post_id'],
                    '_9w_ai_content_hash',
                    Post_Save_Handler::compute_content_hash( $post )
                );
            }
        }

        // Track daily usage — only count pages that were actually checked (not skipped).
        $pages_today += $checked_count;
        set_transient( '9w_ai_scan_pages_today', $pages_today, DAY_IN_SECONDS );

        // Advance offset.
        $next_offset = $offset + self::BATCH_SIZE;

        if ( $next_offset >= count( $urls ) ) {
            $this->mark_scan_complete( count( $urls ) );
        } elseif ( $pages_today >= self::DAILY_PAGE_CAP ) {
            // Hit daily cap mid-scan — pause until tomorrow.
            update_option( '9w_ai_scan_offset', $next_offset );
            $this->pause_scan();
        } else {
            update_option( '9w_ai_scan_offset', $next_offset );
            $delay = $this->get_batch_delay( count( $urls ) );
            wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
        }
    }

    /**
     * Calculate delay between batches based on total site size.
     * Larger sites get longer delays to preserve API rate limits.
     */
    private function get_batch_delay( int $total_pages ): int {
        if ( $total_pages <= 50 ) {
            return 5;
        }
        if ( $total_pages <= 200 ) {
            return 15;
        }
        return 30;
    }

    /**
     * Pause the scan (daily budget hit). Will resume on next cron run.
     */
    private function pause_scan(): void {
        update_option( '9w_ai_scan_paused', true );
        // Schedule resume for tomorrow.
        wp_clear_scheduled_hook( self::CRON_HOOK );
        wp_schedule_single_event( time() + DAY_IN_SECONDS, self::CRON_HOOK );
    }

    /**
     * Resume a paused scan.
     */
    public function resume_scan(): void {
        if ( ! get_option( '9w_ai_scan_paused', false ) ) {
            return;
        }
        update_option( '9w_ai_scan_paused', false );
        delete_transient( '9w_ai_scan_pages_today' );
        wp_clear_scheduled_hook( self::CRON_HOOK );
        $this->run_batch();
    }

    /**
     * Store spell check results in the database.
     */
    public function store_results( array $page, array $errors, string $language ): void {
        global $wpdb;
        $table = $wpdb->prefix . '9w_ai_spelling_errors';

        // Remove previous open errors for this page (keep ignored/fixed).
        $wpdb->delete( $table, [
            'post_id' => $page['post_id'],
            'status'  => 'open',
        ] );

        $now = current_time( 'mysql' );

        foreach ( $errors as $error ) {
            // Skip if this word was already ignored for this page.
            $ignored = $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE post_id = %d AND error_text = %s AND status = 'ignored'",
                $page['post_id'],
                $error['original']
            ) );

            if ( $ignored > 0 ) {
                continue;
            }

            $wpdb->insert( $table, [
                'post_id'    => $page['post_id'],
                'url'        => $page['url'],
                'page_title' => $page['title'],
                'error_text' => $error['original'],
                'suggestion' => $error['suggestion'],
                'error_type' => $error['type'],
                'context'    => $error['context'],
                'language'   => $language,
                'status'     => 'open',
                'scan_date'  => $now,
            ] );
        }
    }

    /**
     * Mark the scan as complete.
     */
    private function mark_scan_complete( int $pages_scanned ): void {
        update_option( '9w_ai_scan_offset', 0 );
        update_option( '9w_ai_scan_in_progress', false );
        update_option( '9w_ai_scan_paused', false );
        update_option( '9w_ai_scan_force', false );
        update_option( '9w_ai_last_scan_complete', current_time( 'mysql' ) );
        update_option( '9w_ai_last_scan_pages', $pages_scanned );
    }

    /**
     * Detect the language of a post (Polylang → WPML → site locale).
     */
    public function detect_page_language( int $post_id ): string {
        if ( function_exists( 'pll_get_post_language' ) ) {
            $lang = pll_get_post_language( $post_id, 'slug' );
            if ( $lang ) {
                return $lang;
            }
        }

        if ( defined( 'ICL_LANGUAGE_CODE' ) ) {
            $details = apply_filters( 'wpml_post_language_details', null, $post_id );
            if ( is_array( $details ) && ! empty( $details['language_code'] ) ) {
                return $details['language_code'];
            }
        }

        return substr( get_locale(), 0, 2 );
    }

    /**
     * Check if a batch is overdue and run it directly.
     * Called from the AJAX status polling endpoint to work around
     * WP Cron not firing on low-traffic / local dev sites.
     */
    public function maybe_run_next_batch(): void {
        $in_progress = get_option( '9w_ai_scan_in_progress', false );
        if ( ! $in_progress ) {
            return;
        }

        // Don't kick paused scans from polling.
        if ( get_option( '9w_ai_scan_paused', false ) ) {
            return;
        }

        $next = wp_next_scheduled( self::CRON_HOOK );

        // If there's a scheduled event that's overdue (or no event at all
        // but a scan is in progress), run the batch now.
        if ( ! $next || $next <= time() ) {
            // Clear the scheduled event so we don't double-run.
            wp_clear_scheduled_hook( self::CRON_HOOK );
            $this->run_batch();
        }
    }

    /**
     * Get the total number of scannable pages (without running a scan).
     */
    public function get_total_pages(): int {
        $settings = get_option( '9w_ai_spell_checker_settings', [] );
        $crawler  = new Crawler();
        return count( $crawler->get_urls( $settings ) );
    }

    /**
     * Get scan progress info.
     */
    public function get_scan_status(): array {
        $settings    = get_option( '9w_ai_spell_checker_settings', [] );
        $in_progress = get_option( '9w_ai_scan_in_progress', false );
        $paused      = get_option( '9w_ai_scan_paused', false );
        $offset      = (int) get_option( '9w_ai_scan_offset', 0 );
        $started_at  = (int) get_option( '9w_ai_scan_started_at', 0 );

        $total_urls = 0;
        if ( $in_progress ) {
            $crawler    = new Crawler();
            $total_urls = count( $crawler->get_urls( $settings ) );
        }

        return [
            'in_progress'    => (bool) $in_progress,
            'paused'         => (bool) $paused,
            'current_offset' => $offset,
            'total_urls'     => $total_urls,
            'started_at'     => $started_at,
            'last_complete'  => get_option( '9w_ai_last_scan_complete', '' ),
            'pages_scanned'  => (int) get_option( '9w_ai_last_scan_pages', 0 ),
            'next_scheduled' => wp_next_scheduled( self::CRON_HOOK ),
            'frequency'      => $settings['scan_frequency'] ?? 'weekly',
        ];
    }
}
