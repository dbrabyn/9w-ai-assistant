<?php

namespace NWAI\Spell_Checker;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Incremental spell checking — checks a single post on save
 * instead of waiting for the next scheduled full-site scan.
 *
 * Published posts are checked via the rendered page (same as the batch scanner).
 * Drafts / pending / private posts are checked from raw post_content.
 */
class Post_Save_Handler {

    public const CRON_HOOK     = '9w_ai_spellcheck_single';
    private const META_HASH    = '_9w_ai_content_hash';
    private const META_PENDING = '_9w_ai_spellcheck_pending';

    /** @var string[] Post statuses eligible for on-save spell checking. */
    private const CHECKABLE_STATUSES = [ 'publish', 'draft', 'pending', 'private' ];

    public function __construct() {
        add_action( 'save_post', [ $this, 'handle_post_save' ], 20, 3 );
        add_action( self::CRON_HOOK, [ $this, 'run_single_check' ] );
        add_action( 'admin_notices', [ $this, 'show_spell_check_notices' ] );
        add_action( 'before_delete_post', [ $this, 'clean_up_post_errors' ] );
    }

    /**
     * Queue a single-post spell check when content changes.
     */
    public function handle_post_save( int $post_id, \WP_Post $post, bool $update ): void {
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        if ( ! in_array( $post->post_status, self::CHECKABLE_STATUSES, true ) ) {
            return;
        }

        $settings = get_option( '9w_ai_spell_checker_settings', [] );
        if ( empty( $settings['enabled'] ?? true ) ) {
            return;
        }
        if ( ! $this->is_scannable_post_type( $post->post_type, $settings ) ) {
            return;
        }

        // Content hash — skip if nothing changed.
        $new_hash = self::compute_content_hash( $post );
        $old_hash = get_post_meta( $post_id, self::META_HASH, true );

        if ( $old_hash === $new_hash ) {
            return;
        }

        update_post_meta( $post_id, self::META_HASH, $new_hash );
        update_post_meta( $post_id, self::META_PENDING, 1 );

        // User-specific transient so the admin notice shows for whoever saved.
        $user_id = get_current_user_id();
        set_transient(
            "9w_ai_spellcheck_queued_{$user_id}_{$post_id}",
            true,
            5 * MINUTE_IN_SECONDS
        );
        delete_transient( "9w_ai_spellcheck_done_{$post_id}" );

        // Clear any previously scheduled check for this post.
        $timestamp = wp_next_scheduled( self::CRON_HOOK, [ $post_id ] );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, self::CRON_HOOK, [ $post_id ] );
        }

        wp_schedule_single_event( time(), self::CRON_HOOK, [ $post_id ] );
        spawn_cron();
    }

    /**
     * Run the spell check for a single post (WP Cron callback).
     */
    public function run_single_check( int $post_id ): void {
        $post = get_post( $post_id );

        if ( ! $post || ! in_array( $post->post_status, self::CHECKABLE_STATUSES, true ) ) {
            delete_post_meta( $post_id, self::META_PENDING );
            return;
        }

        $settings     = get_option( '9w_ai_spell_checker_settings', [] );
        $ignored_urls = array_filter( array_map( 'trim', $settings['ignored_urls'] ?? [] ) );
        $url          = get_permalink( $post_id );

        // Published posts: fetch rendered page. Drafts: use raw content.
        if ( 'publish' === $post->post_status ) {
            $crawler = new Crawler();

            if ( $crawler->is_ignored( $url, $ignored_urls ) ) {
                delete_post_meta( $post_id, self::META_PENDING );
                return;
            }

            $text = $crawler->fetch_text( $url );
        } else {
            $text = wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content );
            $text = trim( preg_replace( '/\s+/', ' ', $text ) );
        }

        if ( empty( $text ) ) {
            delete_post_meta( $post_id, self::META_PENDING );
            return;
        }

        $page = [
            'url'     => $url,
            'post_id' => $post_id,
            'type'    => $post->post_type,
            'title'   => get_the_title( $post_id ),
        ];

        $scheduler = new Scheduler();
        $language  = $scheduler->detect_page_language( $post_id );

        $checker = new Spell_Check();
        $errors  = $checker->check( $text, $language );

        $scheduler->store_results( $page, $errors, $language );

        // Update the hash to the current version (may have changed between queue and run).
        update_post_meta( $post_id, self::META_HASH, self::compute_content_hash( $post ) );
        delete_post_meta( $post_id, self::META_PENDING );

        set_transient(
            "9w_ai_spellcheck_done_{$post_id}",
            count( $errors ),
            10 * MINUTE_IN_SECONDS
        );
    }

    /**
     * Show admin notices on the post edit screen after a spell check.
     */
    public function show_spell_check_notices(): void {
        $screen = get_current_screen();
        if ( ! $screen || 'post' !== $screen->base ) {
            return;
        }

        $post_id = get_the_ID();
        if ( ! $post_id ) {
            return;
        }

        $user_id    = get_current_user_id();
        $queued_key = "9w_ai_spellcheck_queued_{$user_id}_{$post_id}";

        if ( get_transient( $queued_key ) ) {
            $pending = get_post_meta( $post_id, self::META_PENDING, true );

            if ( $pending ) {
                printf(
                    '<div class="notice notice-info is-dismissible"><p>%s</p></div>',
                    esc_html__( 'Spell check is running for this post. Results will appear in the admin bar and dashboard widget shortly.', '9w-ai-assistant' )
                );
                return;
            }

            // Cron finished before this page load — show results.
            delete_transient( $queued_key );
            $this->show_results_notice( $post_id );
            return;
        }

        // Results may have arrived between page loads.
        $done_key    = "9w_ai_spellcheck_done_{$post_id}";
        $error_count = get_transient( $done_key );

        if ( false !== $error_count ) {
            delete_transient( $done_key );
            $this->show_results_notice( $post_id, (int) $error_count );
        }
    }

    /**
     * Remove spelling errors when a post is permanently deleted.
     */
    public function clean_up_post_errors( int $post_id ): void {
        global $wpdb;
        $table = $wpdb->prefix . '9w_ai_spelling_errors';
        $wpdb->delete( $table, [ 'post_id' => $post_id ] );
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function show_results_notice( int $post_id, ?int $error_count = null ): void {
        if ( null === $error_count ) {
            global $wpdb;
            $table       = $wpdb->prefix . '9w_ai_spelling_errors';
            $error_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE post_id = %d AND status = 'open'",
                $post_id
            ) );
        }

        if ( $error_count > 0 ) {
            $dashboard_url = admin_url( 'index.php#9w_ai_spelling_widget' );
            printf(
                '<div class="notice notice-warning is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
                sprintf(
                    /* translators: %d = number of spelling/grammar errors */
                    esc_html( _n(
                        'Spell check found %d error on this page.',
                        'Spell check found %d errors on this page.',
                        $error_count,
                        '9w-ai-assistant'
                    ) ),
                    $error_count
                ),
                esc_url( $dashboard_url ),
                esc_html__( 'View in dashboard', '9w-ai-assistant' )
            );
        } else {
            printf(
                '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                esc_html__( 'Spell check complete — no errors found on this page.', '9w-ai-assistant' )
            );
        }
    }

    /**
     * Compute a content hash for change detection.
     */
    public static function compute_content_hash( \WP_Post $post ): string {
        return md5( $post->post_title . '||' . $post->post_content );
    }

    /**
     * Check if a post type is configured for spell checking.
     */
    private function is_scannable_post_type( string $post_type, array $settings ): bool {
        $configured_types = $settings['post_types'] ?? [];

        if ( empty( $configured_types ) ) {
            $configured_types = array_diff(
                get_post_types( [ 'public' => true ] ),
                [ 'attachment' ]
            );
        }

        return in_array( $post_type, $configured_types, true );
    }
}
