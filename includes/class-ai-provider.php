<?php

namespace NWAI;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Abstract base class for AI providers.
 * Provides shared HTTP logic, rate limit tracking, and error handling.
 */
abstract class AI_Provider implements Providers\Provider_Interface {

    /** @var string Temporary API key for testing (not saved to DB). */
    private string $temp_api_key = '';

    /**
     * Set a temporary API key for testing without saving to DB.
     */
    public function set_temp_api_key( string $key ): void {
        $this->temp_api_key = $key;
    }

    /**
     * Make an HTTP POST request.
     *
     * @param string $url     API endpoint.
     * @param array  $body    Request body (will be JSON-encoded).
     * @param array  $headers Additional headers.
     * @return array Decoded response body.
     * @throws \RuntimeException On HTTP or API error.
     */
    protected function http_post( string $url, array $body, array $headers = [] ): array {
        $default_headers = [
            'Content-Type' => 'application/json',
        ];

        $json_body = wp_json_encode( $body );

        /**
         * Fires before an AI provider API request.
         *
         * @param string $provider_id    Provider identifier (e.g. 'openai', 'gemini').
         * @param int    $tokens_estimate Estimated token count based on request body length.
         */
        do_action( '9w_ai_before_request', $this->get_id(), (int) ( mb_strlen( $json_body ) / 4 ) );

        $response = wp_remote_post( $url, [
            'timeout' => 60,
            'headers' => array_merge( $default_headers, $headers ),
            'body'    => $json_body,
        ] );

        if ( is_wp_error( $response ) ) {
            throw new \RuntimeException(
                sprintf( '%s API error: %s', $this->get_name(), $response->get_error_message() )
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        $body_raw = wp_remote_retrieve_body( $response );
        $data = json_decode( $body_raw, true );

        if ( 429 === $code ) {
            $this->record_rate_limit();
            throw new \RuntimeException(
                sprintf( '%s rate limited. Try again later.', $this->get_name() )
            );
        }

        if ( $code >= 400 ) {
            $error_msg = $data['error']['message'] ?? $data['message'] ?? $body_raw;
            throw new \RuntimeException(
                sprintf( '%s API error (%d): %s', $this->get_name(), $code, $error_msg )
            );
        }

        return $data ?? [];
    }

    /**
     * Get the decrypted API key for this provider.
     */
    protected function get_api_key(): string {
        if ( '' !== $this->temp_api_key ) {
            return $this->temp_api_key;
        }

        $settings  = get_option( '9w_ai_provider_settings', [] );
        $encrypted = $settings['keys'][ $this->get_id() ] ?? '';

        if ( empty( $encrypted ) ) {
            return '';
        }

        return Settings::decrypt_key( $encrypted );
    }

    /**
     * Check if this provider is enabled in settings.
     */
    protected function is_enabled(): bool {
        $settings = get_option( '9w_ai_provider_settings', [] );
        $enabled  = $settings['enabled'] ?? [];

        return in_array( $this->get_id(), $enabled, true );
    }

    /**
     * Record an API call for rate-limit tracking.
     */
    protected function record_call(): void {
        $usage = get_option( '9w_ai_provider_usage', [] );
        $id    = $this->get_id();
        $today = gmdate( 'Y-m-d' );

        if ( ! isset( $usage[ $id ] ) || ( $usage[ $id ]['date'] ?? '' ) !== $today ) {
            $usage[ $id ] = [
                'date'        => $today,
                'calls_today' => 0,
                'minute_calls' => [],
            ];
        }

        $usage[ $id ]['calls_today']++;
        $usage[ $id ]['last_call']     = time();
        $usage[ $id ]['minute_calls'][] = time();

        // Keep only calls from the last 60 seconds for RPM tracking.
        $one_min_ago = time() - 60;
        $usage[ $id ]['minute_calls'] = array_values(
            array_filter( $usage[ $id ]['minute_calls'], fn( $t ) => $t > $one_min_ago )
        );

        update_option( '9w_ai_provider_usage', $usage );
    }

    /**
     * Record that this provider hit a rate limit.
     */
    protected function record_rate_limit(): void {
        $usage = get_option( '9w_ai_provider_usage', [] );
        $id    = $this->get_id();

        $usage[ $id ]['is_rate_limited'] = true;
        $usage[ $id ]['rate_limited_at'] = time();

        update_option( '9w_ai_provider_usage', $usage );
    }

    /**
     * Default rate limit status — subclasses override with provider-specific limits.
     */
    public function get_rate_limit_status(): array {
        $usage     = get_option( '9w_ai_provider_usage', [] );
        $id        = $this->get_id();
        $data      = $usage[ $id ] ?? [];
        $today     = gmdate( 'Y-m-d' );
        $limits    = $this->get_limits();

        // Reset daily counters if it's a new day.
        if ( ( $data['date'] ?? '' ) !== $today ) {
            $data = [ 'date' => $today, 'calls_today' => 0, 'minute_calls' => [] ];
        }

        // Check rate-limit cooldown (5 minutes).
        $is_rate_limited = false;
        if ( ! empty( $data['is_rate_limited'] ) ) {
            if ( time() - ( $data['rate_limited_at'] ?? 0 ) < 300 ) {
                $is_rate_limited = true;
            } else {
                // Cooldown expired — clear flag.
                $data['is_rate_limited'] = false;
                $usage[ $id ] = $data;
                update_option( '9w_ai_provider_usage', $usage );
            }
        }

        $calls_today  = $data['calls_today'] ?? 0;
        $calls_minute = count( $data['minute_calls'] ?? [] );

        return [
            'calls_remaining' => max( 0, $limits['daily'] - $calls_today ),
            'calls_limit'     => $limits['daily'],
            'rpm_remaining'   => max( 0, $limits['rpm'] - $calls_minute ),
            'rpm_limit'       => $limits['rpm'],
            'reset_at'        => strtotime( 'tomorrow midnight' ),
            'is_rate_limited'  => $is_rate_limited || $calls_today >= $limits['daily'] || $calls_minute >= $limits['rpm'],
        ];
    }

    /**
     * Get provider-specific rate limits.
     * Subclasses should override this.
     *
     * @return array{ daily: int, rpm: int }
     */
    protected function get_limits(): array {
        return [
            'daily' => 1000,
            'rpm'   => 30,
        ];
    }

    /**
     * Test the API key by making a minimal request.
     *
     * @return array{ success: bool, message: string }
     */
    public function test_connection(): array {
        try {
            $result = $this->generate_text( 'Reply with exactly: OK', [
                'max_tokens'  => 256,
                'temperature' => 0,
            ] );

            return [
                'success' => true,
                'message' => __( 'Connected', '9w-ai-assistant' ),
            ];
        } catch ( \RuntimeException $e ) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Default spell check implementation via generate_text with a spelling prompt.
     */
    public function check_spelling( string $text, string $language ): array {
        $prompt = sprintf(
            "Check the following text for spelling and grammar errors.\n" .
            "Language: %s.\n" .
            "Return ONLY a JSON array of errors found. Each error should have:\n" .
            "- \"original\": the incorrect text\n" .
            "- \"suggestion\": the corrected text\n" .
            "- \"type\": \"spelling\" | \"grammar\" | \"punctuation\"\n" .
            "- \"context\": the sentence containing the error\n\n" .
            "If no errors are found, return an empty array: []\n\n" .
            "Text to check:\n%s",
            $language,
            $text
        );

        $result = $this->generate_text( $prompt, [
            'max_tokens'  => 2000,
            'temperature' => 0.1,
        ] );

        // Parse the JSON from the response.
        $json_str = $result['text'];
        // Strip markdown code blocks if present.
        $json_str = preg_replace( '/^```(?:json)?\s*/m', '', $json_str );
        $json_str = preg_replace( '/\s*```$/m', '', $json_str );

        $errors = json_decode( trim( $json_str ), true );

        return is_array( $errors ) ? $errors : [];
    }
}
