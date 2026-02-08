<?php

namespace NWAI;

use NWAI\Providers\Provider_Interface;
use NWAI\Providers\Mock_Provider;
use NWAI\Providers\Gemini_Provider;
use NWAI\Providers\Groq_Provider;
use NWAI\Providers\Mistral_Provider;
use NWAI\Providers\OpenAI_Provider;
use NWAI\Providers\Anthropic_Provider;
use NWAI\Providers\DeepSeek_Provider;
use NWAI\Providers\OpenRouter_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AI Router — manages provider rotation and selection.
 *
 * Selection logic:
 * 1. User's own API key provider (highest priority) — always tried first.
 * 2. Free-tier providers, rotated by availability.
 * 3. If all providers are rate-limited, returns an error.
 */
class AI_Router {

    /** @var Provider_Interface[] */
    private array $providers = [];

    public function __construct() {
        $this->register_providers();
    }

    /**
     * Register all known providers.
     */
    private function register_providers(): void {
        $this->providers = [
            'mock'       => new Mock_Provider(),
            'gemini'     => new Gemini_Provider(),
            'groq'       => new Groq_Provider(),
            'mistral'    => new Mistral_Provider(),
            'deepseek'   => new DeepSeek_Provider(),
            'openai'     => new OpenAI_Provider(),
            'anthropic'  => new Anthropic_Provider(),
            'openrouter' => new OpenRouter_Provider(),
        ];
    }

    /**
     * Get the best available provider based on settings and rate limits.
     *
     * Iterates through enabled providers in order. Each provider's
     * is_available() checks: enabled, has API key, and not rate-limited.
     * When a provider hits its rate limit, the next one is tried automatically.
     *
     * @return Provider_Interface
     * @throws \RuntimeException If no provider is available.
     */
    public function get_available_provider(): Provider_Interface {
        $settings = get_option( '9w_ai_provider_settings', [] );
        $priority = $settings['priority'] ?? array_keys( $this->providers );

        foreach ( $priority as $id ) {
            if ( ! isset( $this->providers[ $id ] ) ) {
                continue;
            }

            $provider = $this->providers[ $id ];
            if ( $provider->is_available() ) {
                return $provider;
            }
        }

        throw new \RuntimeException(
            __( 'No AI provider is currently available. All providers are either disabled, missing API keys, or rate-limited. Please check your settings or try again later.', '9w-ai-assistant' )
        );
    }

    /**
     * Get a specific provider by ID.
     */
    public function get_provider( string $id ): ?Provider_Interface {
        return $this->providers[ $id ] ?? null;
    }

    /**
     * Get status of all registered providers.
     *
     * @return array<string, array{ name: string, available: bool, enabled: bool, has_key: bool, rate_limit: array }>
     */
    public function get_all_status(): array {
        $settings = get_option( '9w_ai_provider_settings', [] );
        $enabled  = $settings['enabled'] ?? [];
        $keys     = $settings['keys'] ?? [];
        $status   = [];

        foreach ( $this->providers as $id => $provider ) {
            $status[ $id ] = [
                'name'       => $provider->get_name(),
                'available'  => $provider->is_available(),
                'enabled'    => in_array( $id, $enabled, true ),
                'has_key'    => ! empty( $keys[ $id ] ) || 'mock' === $id,
                'rate_limit' => $provider->get_rate_limit_status(),
            ];
        }

        return $status;
    }
}
