<?php

namespace NWAI\Spell_Checker;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Frontend page crawler — discovers public URLs and extracts visible text.
 */
class Crawler {

    /**
     * Get all public URLs to check.
     *
     * @param array $settings Spell checker settings.
     * @return array List of [ url, post_id, type, title ].
     */
    public function get_urls( array $settings = [] ): array {
        $urls        = [];
        $post_types  = $settings['post_types'] ?? array_diff(
            get_post_types( [ 'public' => true ] ),
            [ 'attachment' ]
        );
        $ignored_urls = array_filter( array_map( 'trim', $settings['ignored_urls'] ?? [] ) );

        foreach ( $post_types as $type ) {
            $posts = get_posts( [
                'post_type'   => $type,
                'post_status' => 'publish',
                'numberposts' => -1,
                'fields'      => 'ids',
            ] );

            foreach ( $posts as $id ) {
                $permalink = get_permalink( $id );

                // Skip ignored URLs.
                if ( $this->is_ignored( $permalink, $ignored_urls ) ) {
                    continue;
                }

                $urls[] = [
                    'url'     => $permalink,
                    'post_id' => (int) $id,
                    'type'    => $type,
                    'title'   => get_the_title( $id ),
                ];
            }
        }

        return $urls;
    }

    /**
     * Fetch rendered page and extract visible text.
     *
     * @param string $url       The URL to fetch.
     * @param string $selectors CSS selector hint (unused — XPath only).
     * @return string Cleaned visible text.
     */
    public function fetch_text( string $url, string $selectors = '' ): string {
        $response = wp_remote_get( $url, [
            'timeout'   => 30,
            'sslverify' => false,
            'headers'   => [
                'Cache-Control'    => 'no-cache',
                'X-9W-Spellcheck' => '1',
            ],
        ] );

        if ( is_wp_error( $response ) ) {
            return '';
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 400 ) {
            return '';
        }

        $html = wp_remote_retrieve_body( $response );
        if ( empty( $html ) ) {
            return '';
        }

        return $this->extract_text( $html, $selectors );
    }

    /**
     * Parse HTML and extract visible text, stripping navigation/chrome.
     */
    private function extract_text( string $html, string $selectors = '' ): string {
        $doc = new \DOMDocument();
        libxml_use_internal_errors( true );
        $doc->loadHTML( mb_convert_encoding( $html, 'HTML-ENTITIES', 'UTF-8' ) );
        libxml_clear_errors();

        $xpath = new \DOMXPath( $doc );

        // Remove non-content elements.
        $remove_tags = [ 'script', 'style', 'nav', 'noscript', 'svg', 'iframe' ];
        foreach ( $remove_tags as $tag ) {
            $nodes = $xpath->query( "//{$tag}" );
            foreach ( $nodes as $node ) {
                $node->parentNode->removeChild( $node );
            }
        }

        // Try to find main content area first.
        $content_queries = [
            '//main',
            '//article',
            '//*[@id="content"]',
            '//*[@id="main-content"]',
            '//*[contains(@class,"entry-content")]',
            '//*[contains(@class,"post-content")]',
        ];

        foreach ( $content_queries as $query ) {
            $nodes = $xpath->query( $query );
            if ( $nodes->length > 0 ) {
                return $this->clean_text( $nodes->item( 0 )->textContent );
            }
        }

        // Fallback: full body text.
        $body = $doc->getElementsByTagName( 'body' );
        if ( $body->length > 0 ) {
            return $this->clean_text( $body->item( 0 )->textContent );
        }

        return '';
    }

    /**
     * Clean extracted text: normalise whitespace, trim.
     */
    private function clean_text( string $text ): string {
        // Collapse whitespace.
        $text = preg_replace( '/[\t ]+/', ' ', $text );
        // Normalise line breaks.
        $text = preg_replace( '/\n{3,}/', "\n\n", $text );
        // Trim each line.
        $lines = array_map( 'trim', explode( "\n", $text ) );
        $text  = implode( "\n", array_filter( $lines ) );

        return trim( $text );
    }

    /**
     * Check if a URL matches any ignored pattern.
     */
    public function is_ignored( string $url, array $ignored_urls ): bool {
        foreach ( $ignored_urls as $pattern ) {
            if ( empty( $pattern ) ) {
                continue;
            }
            // Exact match or simple wildcard.
            if ( $url === $pattern ) {
                return true;
            }
            if ( str_contains( $pattern, '*' ) ) {
                $regex = '#^' . str_replace( '\\*', '.*', preg_quote( $pattern, '#' ) ) . '$#i';
                if ( preg_match( $regex, $url ) ) {
                    return true;
                }
            }
        }

        return false;
    }
}
