<?php

namespace NWAI\Providers;

use NWAI\AI_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * OpenRouter provider.
 * Meta-provider giving access to 200+ models through one API key.
 * OpenAI-compatible format.
 */
class OpenRouter_Provider extends AI_Provider {

    private const API_URL       = 'https://openrouter.ai/api/v1/chat/completions';
    private const DEFAULT_MODEL = 'deepseek/deepseek-chat';

    public function get_name(): string {
        return 'OpenRouter';
    }

    public function get_id(): string {
        return 'openrouter';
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
            'daily' => 10000,
            'rpm'   => 60,
        ];
    }

    /**
     * Get the model to use — user-configured or default.
     */
    private function get_model(): string {
        $settings = get_option( '9w_ai_provider_settings', [] );
        $model    = $settings['openrouter_model'] ?? '';

        return ! empty( $model ) ? $model : self::DEFAULT_MODEL;
    }

    public function generate_text( string $prompt, array $options = [] ): array {
        $api_key = $this->get_api_key();
        if ( empty( $api_key ) ) {
            throw new \RuntimeException( 'OpenRouter API key not configured.' );
        }

        $this->record_call();

        $max_tokens  = $options['max_tokens'] ?? 1024;
        $temperature = $options['temperature'] ?? 0.7;

        $body = [
            'model'       => $this->get_model(),
            'messages'    => [
                [ 'role' => 'user', 'content' => $prompt ],
            ],
            'max_tokens'  => $max_tokens,
            'temperature' => $temperature,
        ];

        $response = $this->http_post( self::API_URL, $body, [
            'Authorization' => 'Bearer ' . $api_key,
            'HTTP-Referer'  => home_url(),
            'X-Title'       => get_bloginfo( 'name' ),
        ] );

        $text = $response['choices'][0]['message']['content'] ?? '';

        if ( empty( $text ) ) {
            $reason = $response['choices'][0]['finish_reason'] ?? 'unknown';
            throw new \RuntimeException( "OpenRouter returned empty response (reason: {$reason})." );
        }

        $tokens_used = ( $response['usage']['total_tokens'] ?? 0 )
            ?: (int) ( mb_strlen( $prompt . $text ) / 4 );

        return [
            'text'        => $text,
            'tokens_used' => $tokens_used,
        ];
    }
}
