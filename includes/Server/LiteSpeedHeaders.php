<?php
/**
 * Native LiteSpeed / OpenLiteSpeed cache header builder and emitter.
 *
 * @package Speedex
 */

namespace Speedex\Server;

use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates and emits standard X-LiteSpeed-* HTTP headers for server-level caching.
 */
final class LiteSpeedHeaders {

	/**
	 * Default prefix applied to Speedex cache tags.
	 */
	const TAG_PREFIX = 'spx_';

	/**
	 * Determine whether native LiteSpeed headers should be active.
	 *
	 * @param ServerDetector $detector Web server detector.
	 * @param Settings       $settings Plugin settings.
	 * @param string|null    $server_software Optional SERVER_SOFTWARE override for testing.
	 * @return bool
	 */
	public function is_active( ServerDetector $detector, Settings $settings, $server_software = null ) {
		if ( ! $settings->get( 'page_cache', false ) ) {
			return false;
		}

		$mode = $detector->resolve_mode( (string) $settings->get( 'server_mode', 'auto' ), $server_software );

		return 'litespeed' === $mode;
	}

	/**
	 * Build the X-LiteSpeed-Cache-Control header value.
	 *
	 * @param bool               $cacheable   Whether the response is cacheable.
	 * @param int                $ttl_seconds Cache lifetime in seconds.
	 * @param bool               $is_public   True for public cache, false for private cache.
	 * @param array<int, string> $extra       Optional extra directives (e.g. 'esi=on').
	 * @return string
	 */
	public function build_cache_control( $cacheable, $ttl_seconds, $is_public = true, array $extra = array() ) {
		if ( ! $cacheable || $ttl_seconds <= 0 ) {
			return 'no-cache';
		}

		$parts = array(
			$is_public ? 'public' : 'private',
			'max-age=' . (int) $ttl_seconds,
		);

		foreach ( $extra as $directive ) {
			$clean = $this->sanitize_token( (string) $directive, '/^[A-Za-z0-9_=\-]+$/' );
			if ( '' !== $clean && ! in_array( $clean, $parts, true ) ) {
				$parts[] = $clean;
			}
		}

		return implode( ',', $parts );
	}

	/**
	 * Build the X-LiteSpeed-Tag header value from a list of raw tags.
	 *
	 * @param array<int, string> $tags   Raw cache tags (e.g. 'front', 'post_42').
	 * @param string             $prefix Optional tag prefix.
	 * @return string Comma-separated sanitized tag list, or empty string when none valid.
	 */
	public function build_tag_header( array $tags, $prefix = self::TAG_PREFIX ) {
		$clean_tags = $this->normalize_tags( $tags, $prefix );

		return implode( ',', $clean_tags );
	}

	/**
	 * Build the X-LiteSpeed-Purge header value.
	 *
	 * @param array<int, string> $tags      Specific tags to purge.
	 * @param bool               $purge_all Whether to purge all cached entries for the site.
	 * @param bool               $stale     Whether to mark entries stale instead of deleting immediately.
	 * @param string             $prefix    Optional tag prefix.
	 * @return string Header value, or empty string when nothing to purge.
	 */
	public function build_purge_header( array $tags = array(), $purge_all = false, $stale = false, $prefix = self::TAG_PREFIX ) {
		$parts = array();

		if ( $stale ) {
			$parts[] = 'stale';
		}

		if ( $purge_all ) {
			$parts[] = '*';
			return implode( ',', $parts );
		}

		$clean_tags = $this->normalize_tags( $tags, $prefix );
		foreach ( $clean_tags as $tag ) {
			$parts[] = 'tag=' . $tag;
		}

		if ( empty( $parts ) || ( 1 === count( $parts ) && 'stale' === $parts[0] ) ) {
			return '';
		}

		return implode( ',', $parts );
	}

	/**
	 * Build the X-LiteSpeed-Vary header value.
	 *
	 * @param array<int, string> $cookies  Cookie names that affect the cached output.
	 * @param array<int, string> $env_keys Server environment keys that affect output.
	 * @return string Header value, or empty string when no vary rules apply.
	 */
	public function build_vary_header( array $cookies = array(), array $env_keys = array() ) {
		$parts = array();

		foreach ( $cookies as $cookie ) {
			$clean = $this->sanitize_token( (string) $cookie, '/^[A-Za-z0-9_\-.]+$/' );
			if ( '' !== $clean ) {
				$entry = 'cookie=' . $clean;
				if ( ! in_array( $entry, $parts, true ) ) {
					$parts[] = $entry;
				}
			}
		}

		foreach ( $env_keys as $key ) {
			$clean = $this->sanitize_token( (string) $key, '/^[A-Za-z0-9_\-.]+$/' );
			if ( '' !== $clean ) {
				$entry = 'env=' . $clean;
				if ( ! in_array( $entry, $parts, true ) ) {
					$parts[] = $entry;
				}
			}
		}

		return implode( ',', $parts );
	}

	/**
	 * Assemble the complete set of X-LiteSpeed-* response headers.
	 *
	 * @param array<string, mixed> $args {
	 *     Optional header arguments.
	 *
	 *     @type bool               $cacheable   Whether the response can be cached. Default true.
	 *     @type int                $ttl_seconds Cache lifetime in seconds. Default 36000 (10h).
	 *     @type bool               $is_public   Public vs private cache. Default true.
	 *     @type array<int, string> $extra       Extra cache-control directives. Default empty.
	 *     @type array<int, string> $tags        Cache tags for targeted invalidation. Default empty.
	 *     @type array<int, string> $cookies     Vary cookies. Default empty.
	 *     @type array<int, string> $env_keys    Vary environment keys. Default empty.
	 * }
	 * @return array<string, string> Map of header name => header value.
	 */
	public function get_response_headers( array $args = array() ) {
		$cacheable   = isset( $args['cacheable'] ) ? (bool) $args['cacheable'] : true;
		$ttl_seconds = isset( $args['ttl_seconds'] ) ? (int) $args['ttl_seconds'] : 36000;
		$is_public   = isset( $args['is_public'] ) ? (bool) $args['is_public'] : true;
		$extra       = isset( $args['extra'] ) && is_array( $args['extra'] ) ? $args['extra'] : array();
		$tags        = isset( $args['tags'] ) && is_array( $args['tags'] ) ? $args['tags'] : array();
		$cookies     = isset( $args['cookies'] ) && is_array( $args['cookies'] ) ? $args['cookies'] : array();
		$env_keys    = isset( $args['env_keys'] ) && is_array( $args['env_keys'] ) ? $args['env_keys'] : array();

		$headers = array(
			'X-LiteSpeed-Cache-Control' => $this->build_cache_control( $cacheable, $ttl_seconds, $is_public, $extra ),
		);

		$tag_header = $this->build_tag_header( $tags );
		if ( '' !== $tag_header ) {
			$headers['X-LiteSpeed-Tag'] = $tag_header;
		}

		$vary_header = $this->build_vary_header( $cookies, $env_keys );
		if ( '' !== $vary_header ) {
			$headers['X-LiteSpeed-Vary'] = $vary_header;
		}

		return $headers;
	}

	/**
	 * Emit a map of HTTP headers safely if headers have not yet been sent.
	 *
	 * @param array<string, string> $headers Header map produced by get_response_headers().
	 * @return bool True if headers were emitted, false otherwise.
	 */
	public function emit_headers( array $headers ) {
		if ( headers_sent() || empty( $headers ) ) {
			return false;
		}

		foreach ( $headers as $name => $value ) {
			if ( '' === $name || '' === $value ) {
				continue;
			}
			// Prevent header injection by stripping CR/LF characters.
			$safe_name  = str_replace( array( "\r", "\n" ), '', (string) $name );
			$safe_value = str_replace( array( "\r", "\n" ), '', (string) $value );
			header( $safe_name . ': ' . $safe_value );
		}

		return true;
	}

	/**
	 * Sanitize, prefix, and deduplicate cache tags.
	 *
	 * @param array<int, string> $tags   Raw tag list.
	 * @param string             $prefix Tag prefix.
	 * @return array<int, string>
	 */
	private function normalize_tags( array $tags, $prefix ) {
		$clean_prefix = $this->sanitize_token( (string) $prefix, '/^[A-Za-z0-9_\-]+$/' );
		$result       = array();

		foreach ( $tags as $tag ) {
			$clean = $this->sanitize_token( (string) $tag, '/^[A-Za-z0-9._\-]+$/' );
			if ( '' === $clean ) {
				continue;
			}
			$full = ( '' !== $clean_prefix && 0 !== strpos( $clean, $clean_prefix ) )
				? $clean_prefix . $clean
				: $clean;

			if ( ! in_array( $full, $result, true ) ) {
				$result[] = $full;
			}
		}

		return $result;
	}

	/**
	 * Validate a token strictly against an allowlist regular expression.
	 *
	 * @param string $value   Raw token string.
	 * @param string $pattern Regex pattern to match.
	 * @return string Trimmed value when valid, empty string otherwise.
	 */
	private function sanitize_token( $value, $pattern ) {
		$trimmed = trim( $value );
		if ( '' === $trimmed ) {
			return '';
		}

		return 1 === preg_match( $pattern, $trimmed ) ? $trimmed : '';
	}
}
