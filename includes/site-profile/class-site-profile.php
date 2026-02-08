<?php

namespace NWAI\Site_Profile;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Site Profile helper — reads and compiles site identity into prompt context.
 */
class Site_Profile {

    private array $profile;

    public function __construct() {
        $this->profile = get_option( '9w_ai_site_profile', [] );
    }

    /**
     * Whether the site profile has been filled out (at least the description).
     */
    public function is_configured(): bool {
        return ! empty( $this->profile['description'] );
    }

    /**
     * Get the raw profile data.
     */
    public function get_data(): array {
        return $this->profile;
    }

    /**
     * Compile the site profile into a prompt block.
     */
    public function compile_prompt_block(): string {
        if ( ! $this->is_configured() ) {
            return '';
        }

        $lines = [];

        // Site identity.
        $lines[] = 'SITE IDENTITY:';
        if ( ! empty( $this->profile['description'] ) ) {
            $lines[] = '- About: ' . $this->profile['description'];
        }
        if ( ! empty( $this->profile['site_type'] ) ) {
            $type_label = $this->profile['site_type'];
            if ( 'other' === $type_label && ! empty( $this->profile['site_type_other'] ) ) {
                $type_label = $this->profile['site_type_other'];
            }
            $lines[] = '- Type: ' . str_replace( '_', ' ', $type_label );
        }
        if ( ! empty( $this->profile['industry'] ) ) {
            $lines[] = '- Industry: ' . $this->profile['industry'];
        }
        if ( ! empty( $this->profile['geographic_focus'] ) ) {
            $lines[] = '- Location/focus: ' . $this->profile['geographic_focus'];
        }

        // Audience.
        $lines[] = '';
        $lines[] = 'AUDIENCE:';
        if ( ! empty( $this->profile['audience_description'] ) ) {
            $lines[] = '- ' . $this->profile['audience_description'];
        }
        if ( ! empty( $this->profile['audience_expertise'] ) ) {
            $expertise_map = [
                'beginner'      => 'Explain all terminology, assume no prior knowledge',
                'knowledgeable' => 'Use domain terminology freely, audience knows the subject',
                'expert'        => 'Assume deep technical knowledge, be precise and concise',
            ];
            $lines[] = '- Expertise: ' . ( $expertise_map[ $this->profile['audience_expertise'] ] ?? '' );
        }
        if ( ! empty( $this->profile['address_mode'] ) ) {
            $address_map = [
                'formal'       => 'Use formal register (e.g. "vous" in French, formal "you" in English)',
                'informal'     => 'Use informal/casual register (e.g. "tu" in French, casual "you" in English)',
                'third_person' => 'Use third person or impersonal constructions — avoid addressing the reader directly',
            ];
            $lines[] = '- ' . ( $address_map[ $this->profile['address_mode'] ] ?? 'Formal register' );
        }

        // Terminology.
        if ( ! empty( $this->profile['domain_terms'] ) ) {
            $lines[] = '';
            $lines[] = 'TERMINOLOGY:';
            $lines[] = '- Use these terms naturally: ' . implode( ', ', $this->profile['domain_terms'] );
        }
        if ( ! empty( $this->profile['avoid_terms'] ) ) {
            $lines[] = '- AVOID these words/phrases: ' . implode( ', ', $this->profile['avoid_terms'] );
        }

        return implode( "\n", $lines );
    }

    /**
     * Get completion status — which sections are filled.
     *
     * @return array<string, bool>
     */
    public function get_completion_status(): array {
        return [
            'description' => ! empty( $this->profile['description'] ),
            'site_type'   => ! empty( $this->profile['site_type'] ),
            'industry'    => ! empty( $this->profile['industry'] ),
            'audience'    => ! empty( $this->profile['audience_description'] ),
            'expertise'   => ! empty( $this->profile['audience_expertise'] ),
            'address'     => ! empty( $this->profile['address_mode'] ),
            'terms'       => ! empty( $this->profile['domain_terms'] ),
        ];
    }
}
