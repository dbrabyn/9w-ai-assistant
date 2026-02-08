<?php

namespace NWAI\Providers;

use NWAI\AI_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Anthropic Claude provider.
 * Requires API key with credits.
 * Uses Anthropic Messages API format.
 */
class Anthropic_Provider extends AI_Provider {

    private const API_URL = 'https://api.anthropic.com/v1/messages';
    private const MODEL   = 'claude-sonnet-4-5-20250929';

    public function get_name(): string {
        return 'Anthropic Claude';
    }

    public function get_id(): string {
        return 'anthropic';
    }

    public function is_available(): bool {
        if ( ! $this->is_enabled() ) {
            return false;
        }

        if ( empty( $this->get_api_key() ) ) {
            return false;
        }

        $status = $this->get_rate_limit_status();
        return ! $status['is_rate_limited'];
    }

    protected function get_limits(): array {
        return [
            'daily' => 5000,
            'rpm'   => 50,
        ];
    }

    public function generate_text( string $prompt, array $options = [] ): array {
        $api_key = $this->get_api_key();
        if ( empty( $api_key ) ) {
            throw new \RuntimeException( 'Anthropic API key not configured.' );
        }

        $this->record_call();

        $max_tokens  = $options['max_tokens'] ?? 1024;
        $temperature = $options['temperature'] ?? 0.7;

        $body = [
            'model'      => self::MODEL,
            'max_tokens' => $max_tokens,
            'messages'   => [
                [ 'role' => 'user', 'content' => $prompt ],
            ],
        ];

        // Anthropic does not support temperature > 1.
        if ( $temperature <= 1.0 ) {
            $body['temperature'] = $temperature;
        }

        $response = $this->http_post( self::API_URL, $body, [
            'x-api-key'         => $api_key,
            'anthropic-version' => '2023-06-01',
        ] );

        // Anthropic Messages API response format.
        $text = '';
        foreach ( ( $response['content'] ?? [] ) as $block ) {
            if ( 'text' === ( $block['type'] ?? '' ) ) {
                $text .= $block['text'];
            }
        }

        if ( empty( $text ) ) {
            $stop_reason = $response['stop_reason'] ?? 'unknown';
            throw new \RuntimeException( "Anthropic returned empty response (reason: {$stop_reason})." );
        }

        $input_tokens  = $response['usage']['input_tokens'] ?? 0;
        $output_tokens = $response['usage']['output_tokens'] ?? 0;
        $tokens_used   = ( $input_tokens + $output_tokens )
            ?: (int) ( mb_strlen( $prompt . $text ) / 4 );

        return [
            'text'        => $text,
            'tokens_used' => $tokens_used,
        ];
    }
}
