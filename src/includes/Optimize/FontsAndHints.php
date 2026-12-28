<?php
/**
 * Font optimization and Resource Hints builder.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Improves FCP/LCP/CLS through font-display swap, WOFF2 preloading, and safe resource hints.
 */
final class FontsAndHints {

	/**
	 * Ensure every @font-face block declares font-display: swap when omitted.
	 *
	 * @param string $css Raw CSS source.
	 * @return string Updated CSS source.
	 */
	public function ensure_font_display_swap( $css ) {
		$css = (string) $css;
		if ( '' === $css || false === stripos( $css, '@font-face' ) ) {
			return $css;
		}

		$updated = preg_replace_callback(
			'/@font-face\s*\{([^}]*)\}/i',
			static function ( $matches ) {
				$body = $matches[1];
				if ( 1 === preg_match( '/\bfont-display\s*:/i', $body ) ) {
					return $matches[0];
				}
				$trimmed = rtrim( $body, " \t\r\n;" );
				return '@font-face {' . $trimmed . '; font-display: swap; }';
			},
			$css
		);

		return is_string( $updated ) ? $updated : $css;
	}

	/**
	 * Remove Google Fonts stylesheet and preconnect links from HTML markup.
	 *
	 * @param string $html Rendered HTML document.
	 * @return string Cleaned HTML document.
	 */
	public function strip_google_fonts( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return '';
		}

		$cleaned = preg_replace(
			'#<link\b[^>]*href\s*=\s*["\'][^"\']*(?:fonts\.googleapis\.com|fonts\.gstatic\.com)[^"\']*["\'][^>]*>\s*#i',
			'',
			$html
		);

		return is_string( $cleaned ) ? $cleaned : $html;
	}

	/**
	 * Build a strictly escaped <link rel="preload"> HTML tag.
	 *
	 * @param string $url           Resource URL.
	 * @param string $as            Resource type (e.g. 'font', 'image', 'style', 'script').
	 * @param string $mime          Optional MIME type (e.g. 'font/woff2').
	 * @param bool   $crossorigin   Whether to include crossorigin attribute.
	 * @param string $fetchpriority Optional fetchpriority ('high', 'low', 'auto').
	 * @return string HTML tag, or empty string when URL or type is invalid.
	 */
	public function build_preload_tag( $url, $as, $mime = '', $crossorigin = false, $fetchpriority = '' ) {
		$safe_url = $this->sanitize_url( $url );
		$safe_as  = strtolower( trim( (string) $as ) );
		$allowed  = array( 'font', 'image', 'style', 'script', 'fetch' );

		if ( '' === $safe_url || ! in_array( $safe_as, $allowed, true ) ) {
			return '';
		}

		$attrs = array(
			'rel="preload"',
			'as="' . $this->escape_attr( $safe_as ) . '"',
			'href="' . $this->escape_attr( $safe_url ) . '"',
		);

		$safe_mime = trim( (string) $mime );
		if ( '' !== $safe_mime && 1 === preg_match( '/^[a-z0-9.\-]+\/[a-z0-9.\-+]+$/i', $safe_mime ) ) {
			$attrs[] = 'type="' . $this->escape_attr( $safe_mime ) . '"';
		}

		if ( $crossorigin || 'font' === $safe_as ) {
			$attrs[] = 'crossorigin';
		}

		$priority = strtolower( trim( (string) $fetchpriority ) );
		if ( in_array( $priority, array( 'high', 'low', 'auto' ), true ) ) {
			$attrs[] = 'fetchpriority="' . $priority . '"';
		}

		return '<link ' . implode( ' ', $attrs ) . '>';
	}

	/**
	 * Build deduplicated preconnect, dns-prefetch, and WOFF2 font preload tags.
	 *
	 * @param array<int, string> $preconnect    Origin URLs for preconnect.
	 * @param array<int, string> $dns_prefetch  Origin URLs for dns-prefetch.
	 * @param array<int, string> $preload_fonts WOFF2 font URLs to preload.
	 * @return array<int, string> Ordered list of escaped <link> HTML tags.
	 */
	public function build_resource_hints( array $preconnect = array(), array $dns_prefetch = array(), array $preload_fonts = array() ) {
		$tags = array();
		$seen = array();

		foreach ( $preconnect as $origin ) {
			$clean = $this->sanitize_origin( $origin );
			if ( '' !== $clean && empty( $seen[ 'pre:' . $clean ] ) ) {
				$seen[ 'pre:' . $clean ] = true;
				$tags[]                  = '<link rel="preconnect" href="' . $this->escape_attr( $clean ) . '" crossorigin>';
			}
		}

		foreach ( $dns_prefetch as $origin ) {
			$clean = $this->sanitize_origin( $origin );
			if ( '' !== $clean && empty( $seen[ 'dns:' . $clean ] ) ) {
				$seen[ 'dns:' . $clean ] = true;
				$tags[]                  = '<link rel="dns-prefetch" href="' . $this->escape_attr( $clean ) . '">';
			}
		}

		foreach ( $preload_fonts as $font_url ) {
			$clean = $this->sanitize_url( $font_url );
			if ( '' !== $clean && empty( $seen[ 'font:' . $clean ] ) ) {
				$seen[ 'font:' . $clean ] = true;
				$tag                      = $this->build_preload_tag( $clean, 'font', 'font/woff2', true );
				if ( '' !== $tag ) {
					$tags[] = $tag;
				}
			}
		}

		return $tags;
	}

	/**
	 * Normalize and validate an origin URL (scheme://host).
	 *
	 * @param string $origin Raw origin URL.
	 * @return string
	 */
	private function sanitize_origin( $origin ) {
		$url = $this->sanitize_url( $origin );
		if ( '' === $url ) {
			return '';
		}

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url ) : parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		return $scheme . '://' . strtolower( (string) $parts['host'] );
	}

	/**
	 * Sanitize a URL safely in both WordPress and standalone test contexts.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private function sanitize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		return function_exists( 'esc_url_raw' ) ? esc_url_raw( $url ) : ( filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '' );
	}

	/**
	 * Escape an HTML attribute value safely.
	 *
	 * @param string $value Raw attribute value.
	 * @return string
	 */
	private function escape_attr( $value ) {
		return function_exists( 'esc_attr' )
			? esc_attr( $value )
			: htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}
}
