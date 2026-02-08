<?php

namespace NWAI\Providers;

use NWAI\AI_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mistral AI provider.
 * Free tier via La Plateforme API.
 * Uses OpenAI-compatible API format.
 */
class Mistral_Provider extends AI_Provider {

    private const API_URL = 'https://api.mistral.ai/v1/chat/completions';
    private const MODEL   = 'mistral-small-latest';

    public function get_name(): string {
        return 'Mistral AI';
    }

    public function get_id(): string {
        return 'mistral';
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
            'daily' => 2000,
            'rpm'   => 30,
        ];
    }

    public function generate_text( string $prompt, array $options = [] ): array {
        $api_key = $this->get_api_key();
        if ( empty( $api_key ) ) {
            throw new \RuntimeException( 'Mistral API key not configured.' );
        }

        $this->record_call();

        $max_tokens  = $options['max_tokens'] ?? 1024;
        $temperature = $options['temperature'] ?? 0.7;

        $body = [
            'model'       => self::MODEL,
            'messages'    => [
                [ 'role' => 'user', 'content' => $prompt ],
            ],
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
        ];

        $response = $this->http_post( self::API_URL, $body, [
            'Authorization' => 'Bearer ' . $api_key,
        ] );

        $text = $response['choices'][0]['message']['content'] ?? '';

        if ( empty( $text ) ) {
            $reason = $response['choices'][0]['finish_reason'] ?? 'unknown';
            throw new \RuntimeException( "Mistral returned empty response (reason: {$reason})." );
        }

        $tokens_used = ( $response['usage']['total_tokens'] ?? 0 )
            ?: (int) ( mb_strlen( $prompt . $text ) / 4 );

        return [
            'text'        => $text,
            'tokens_used' => $tokens_used,
        ];
    }
}
