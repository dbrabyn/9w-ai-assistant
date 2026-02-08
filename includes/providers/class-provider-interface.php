<?php

namespace NWAI\Providers;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Interface that all AI providers must implement.
 */
interface Provider_Interface {

    /**
     * Human-readable provider name.
     */
    public function get_name(): string;

    /**
     * Unique provider identifier (slug).
     */
    public function get_id(): string;

    /**
     * Whether this provider can currently handle requests.
     * Checks: enabled in settings, has valid key or free tier, not rate-limited.
     */
    public function is_available(): bool;

    /**
     * Rate limit status for this provider.
     *
     * @return array{
     *     calls_remaining: int,
     *     calls_limit: int,
     *     reset_at: int,
     *     is_rate_limited: bool
     * }
     */
    public function get_rate_limit_status(): array;

    /**
     * Generate text from a prompt.
     *
     * @param string $prompt  The full prompt to send.
     * @param array  $options Optional parameters (max_tokens, temperature, etc.).
     * @return array{ text: string, tokens_used: int }
     * @throws \RuntimeException On API error.
     */
    public function generate_text( string $prompt, array $options = [] ): array;

    /**
     * Check text for spelling/grammar errors.
     *
     * @param string $text     The text to check.
     * @param string $language Language code (e.g., 'fr', 'en').
     * @return array List of errors with keys: original, suggestion, type, context.
     */
    public function check_spelling( string $text, string $language ): array;
}
