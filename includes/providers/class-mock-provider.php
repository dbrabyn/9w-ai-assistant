<?php

namespace NWAI\Providers;

use NWAI\AI_Provider;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Mock AI provider for development and testing.
 * Returns realistic placeholder text without any API calls.
 */
class Mock_Provider extends AI_Provider {

    public function get_name(): string {
        return 'Mock (Development)';
    }

    public function get_id(): string {
        return 'mock';
    }

    public function is_available(): bool {
        return $this->is_enabled();
    }

    public function get_rate_limit_status(): array {
        return [
            'calls_remaining' => 999,
            'calls_limit'     => 999,
            'rpm_remaining'   => 99,
            'rpm_limit'       => 99,
            'reset_at'        => 0,
            'is_rate_limited'  => false,
        ];
    }

    protected function get_limits(): array {
        return [ 'daily' => 9999, 'rpm' => 99 ];
    }

    public function generate_text( string $prompt, array $options = [] ): array {
        $this->record_call();

        // Simulate a short delay.
        usleep( 300000 ); // 300ms

        // Bulk repeater prompt — return mock JSON array.
        if ( str_contains( $prompt, 'JSON array' ) && str_contains( $prompt, 'repeater' ) ) {
            $text = $this->generate_mock_bulk_response( $prompt );
            return [
                'text'        => $text,
                'tokens_used' => mb_strlen( $text ) / 4,
            ];
        }

        $mode = $this->detect_mode( $prompt );
        $language = $this->detect_language( $prompt );
        $text = $this->generate_mock_text( $mode, $language, $prompt );

        return [
            'text'        => $text,
            'tokens_used' => mb_strlen( $text ) / 4, // Rough estimate.
        ];
    }

    public function check_spelling( string $text, string $language ): array {
        $this->record_call();

        // Return a sample error for testing.
        return [
            [
                'original'   => 'teh',
                'suggestion' => 'the',
                'type'       => 'spelling',
                'context'    => 'This is teh sample text.',
            ],
        ];
    }

    /**
     * Detect the generation mode from the prompt.
     */
    private function detect_mode( string $prompt ): string {
        $prompt_lower = mb_strtolower( $prompt );

        if ( str_contains( $prompt_lower, 'shorter' ) || str_contains( $prompt_lower, 'raccourcir' ) ) {
            return 'shorter';
        }
        if ( str_contains( $prompt_lower, 'longer' ) || str_contains( $prompt_lower, 'allonger' ) ) {
            return 'longer';
        }
        if ( str_contains( $prompt_lower, 'improve' ) || str_contains( $prompt_lower, 'améliorer' ) ) {
            return 'improve';
        }

        return 'generate';
    }

    /**
     * Detect target language from the prompt.
     */
    private function detect_language( string $prompt ): string {
        $prompt_lower = mb_strtolower( $prompt );

        if ( str_contains( $prompt_lower, 'language: fr' ) || str_contains( $prompt_lower, 'langue: fr' ) ) {
            return 'fr';
        }

        return 'en';
    }

    /**
     * Generate a mock JSON array response for bulk repeater fill.
     */
    private function generate_mock_bulk_response( string $prompt ): string {
        // Parse row count from prompt.
        $row_count = 3;
        if ( preg_match( '/exactly\s+(\d+)\s+rows/i', $prompt, $m ) ) {
            $row_count = (int) $m[1];
        }

        // Parse field keys from prompt.
        $keys = [];
        if ( preg_match( '/exact keys:\s*(.+)/i', $prompt, $m ) ) {
            preg_match_all( '/"([^"]+)"/', $m[1], $key_matches );
            $keys = $key_matches[1] ?? [];
        }

        if ( empty( $keys ) ) {
            $keys = [ 'field_1', 'field_2' ];
        }

        $rows = [];
        for ( $i = 1; $i <= $row_count; $i++ ) {
            $row = [];
            foreach ( $keys as $key ) {
                $row[ $key ] = "Mock content for row {$i}, field \"{$key}\"";
            }
            $rows[] = $row;
        }

        return wp_json_encode( $rows );
    }

    /**
     * Generate realistic mock text based on mode and language.
     */
    private function generate_mock_text( string $mode, string $language, string $prompt ): string {
        $fr_samples = [
            'generate' => [
                "Découvrez un parcours exceptionnel à travers les paysages alpins les plus spectaculaires. Cette épreuve vous emmènera au cœur de la montagne, entre sommets enneigés et vallées verdoyantes.",
                "Un événement unique qui rassemble les passionnés de trail running dans un cadre naturel d'exception. Venez vivre l'aventure et repousser vos limites sur nos sentiers balisés.",
                "Au programme : des sentiers techniques, des panoramas à couper le souffle et une ambiance conviviale qui fait la renommée de nos courses depuis plus de dix ans.",
            ],
            'improve' => [
                "Vivez une expérience trail inoubliable au cœur des Alpes françaises. Notre parcours soigneusement balisé vous guidera à travers des paysages d'une beauté saisissante, des alpages fleuris aux crêtes vertigineuses.",
            ],
            'shorter' => [
                "Un trail alpin d'exception. Parcours balisé, ravitaillements complets, ambiance unique.",
            ],
            'longer' => [
                "Découvrez un parcours exceptionnel à travers les paysages alpins les plus spectaculaires de la région. Cette épreuve, reconnue par l'ITRA, vous emmènera au cœur de la montagne, entre sommets enneigés et vallées verdoyantes. Avec un dénivelé positif de plus de 3 000 mètres et des passages techniques qui mettront à l'épreuve votre endurance, cette course est un véritable défi pour les traileurs confirmés. Les ravitaillements sont répartis tous les 10 km et notre équipe de bénévoles vous accompagnera tout au long du parcours. N'attendez plus pour vous inscrire !",
            ],
        ];

        $en_samples = [
            'generate' => [
                "Discover an exceptional trail through the most spectacular Alpine landscapes. This event will take you to the heart of the mountains, between snow-capped peaks and lush green valleys.",
                "A unique event bringing together trail running enthusiasts in an outstanding natural setting. Come experience the adventure on our carefully marked trails.",
                "On the program: technical trails, breathtaking panoramas, and the friendly atmosphere that has made our races famous for over a decade.",
            ],
            'improve' => [
                "Experience an unforgettable trail running adventure in the heart of the French Alps. Our carefully marked course will guide you through landscapes of striking beauty, from flowering alpine meadows to soaring ridgelines.",
            ],
            'shorter' => [
                "An exceptional Alpine trail. Marked course, full aid stations, unique atmosphere.",
            ],
            'longer' => [
                "Discover an exceptional course through the region's most spectacular Alpine landscapes. This ITRA-certified event will take you to the heart of the mountains, between snow-capped peaks and lush green valleys. With over 3,000 meters of elevation gain and technical passages that will test your endurance, this race is a true challenge for experienced trail runners. Aid stations are spaced every 10 km, and our volunteer team will support you throughout the course. Don't wait to register!",
            ],
        ];

        $samples = ( 'fr' === $language ) ? $fr_samples : $en_samples;
        $pool    = $samples[ $mode ] ?? $samples['generate'];

        return $pool[ array_rand( $pool ) ];
    }
}
