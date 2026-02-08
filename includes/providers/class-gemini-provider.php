<?php

namespace NWAI\Providers;

use NWAI\AI_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Google Gemini AI provider.
 * Free tier: 15 RPM / 1,500 RPD / 1M tokens per day.
 */
class Gemini_Provider extends AI_Provider {

    private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';
    private const MODEL    = 'gemini-2.0-flash';

    public function get_name(): string {
        return 'Google Gemini';
    }

    public function get_id(): string {
        return 'gemini';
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
            'daily' => 1500,
            'rpm'   => 15,
        ];
    }

    public function generate_text( string $prompt, array $options = [] ): array {
        $api_key = $this->get_api_key();
        if ( empty( $api_key ) ) {
            throw new \RuntimeException( 'Gemini API key not configured.' );
        }

        $this->record_call();

        $max_tokens  = $options['max_tokens'] ?? 1024;
        $temperature = $options['temperature'] ?? 0.7;

        $url = self::API_BASE . self::MODEL . ':generateContent?key=' . urlencode( $api_key );

        $body = [
            'contents' => [
                [
                    'parts' => [
                        [ 'text' => $prompt ],
                    ],
                ],
            ],
            'generationConfig' => [
                'maxOutputTokens' => $max_tokens,
                'temperature'     => $temperature,
            ],
        ];

        $response = $this->http_post( $url, $body );

        // Extract generated text from Gemini response.
        $text = $response['candidates'][0]['content']['parts'][0]['text'] ?? '';

        if ( empty( $text ) ) {
            $block_reason = $response['candidates'][0]['finishReason'] ?? 'unknown';
            throw new \RuntimeException( "Gemini returned empty response (reason: {$block_reason})." );
        }

        // Estimate tokens used.
        $tokens_used = ( $response['usageMetadata']['totalTokenCount'] ?? 0 )
            ?: (int) ( mb_strlen( $prompt . $text ) / 4 );

        return [
            'text'        => $text,
            'tokens_used' => $tokens_used,
        ];
    }
}
