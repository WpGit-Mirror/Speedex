<?php
/**
 * Safe cache file path resolution and expiration checks.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps HTTP request coordinates to normalized, traversal-safe cache file paths.
 */
final class PageFile {

	/**
	 * Resolve the absolute file path for a cached page variant.
	 *
	 * @param string $base_dir    Base Speedex cache directory (e.g. wp-content/cache/speedex).
	 * @param string $host        HTTP host header.
	 * @param string $request_uri Request URI (path + optional query).
	 * @param bool                    $is_mobile         Whether this variant is for mobile devices.
	 * @param bool                    $is_ssl            Whether the request is HTTPS.
	 * @param array<int, string>|null $pagination_params Optional allowed pagination parameter names.
	 * @return string Empty string if host or path is invalid.
	 */
	public function path_for_request( $base_dir, $host, $request_uri, $is_mobile = false, $is_ssl = true, array $pagination_params = null ) {
		$base_dir = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );
		if ( '' === $base_dir ) {
			return '';
		}

		$safe_host = $this->sanitize_host( $host );
		if ( '' === $safe_host ) {
			return '';
		}

		$safe_path  = $this->sanitize_uri_path( $request_uri );
		$page_token = $this->pagination_subdir( $request_uri, $pagination_params );
		$scheme     = $is_ssl ? 'https' : 'http';
		$filename   = $is_mobile ? 'index-mobile.html' : 'index.html';

		$relative = '' === $safe_path ? '' : $safe_path . '/';
		if ( '' !== $page_token ) {
			$relative .= $page_token . '/';
		}

		return $base_dir . '/pages/' . $scheme . '/' . $safe_host . '/' . $relative . $filename;
	}

	/**
	 * Build a deterministic subdirectory token for safe numeric pagination query parameters.
	 *
	 * @param string                  $request_uri       Raw request URI including optional query string.
	 * @param array<int, string>|null $pagination_params Optional allowed pagination parameter names.
	 * @return string e.g. '__q-pg-2', or empty string when no pagination query exists.
	 */
	public function pagination_subdir( $request_uri, array $pagination_params = null ) {
		$pos = strpos( (string) $request_uri, '?' );
		if ( false === $pos ) {
			return '';
		}

		$query_str = substr( (string) $request_uri, $pos + 1 );
		if ( '' === $query_str ) {
			return '';
		}

		$params = array();
		parse_str( $query_str, $params );
		if ( ! is_array( $params ) || empty( $params ) ) {
			return '';
		}

		$allowed_raw = null === $pagination_params ? Rules::PAGINATION_PARAMS : $pagination_params;
		$allowed     = array();
		foreach ( $allowed_raw as $name ) {
			$clean = strtolower( trim( (string) $name ) );
			if ( '' !== $clean ) {
				$allowed[] = $clean;
			}
		}

		$parts = array();
		ksort( $params );
		foreach ( $params as $key => $value ) {
			$lower = strtolower( (string) $key );
			if ( in_array( $lower, $allowed, true ) && is_scalar( $value ) && 1 === preg_match( '/^[1-9][0-9]{0,3}$/', (string) $value ) ) {
				$parts[] = $lower . '-' . (string) $value;
			}
		}

		return empty( $parts ) ? '' : '__q-' . implode( '-', $parts );
	}

	/**
	 * Check whether a cache file is missing or older than the configured TTL.
	 *
	 * @param string   $file_path   Absolute cache file path.
	 * @param int      $ttl_seconds Maximum age in seconds.
	 * @param int|null $now         Optional timestamp override for testing.
	 * @return bool
	 */
	public function is_expired( $file_path, $ttl_seconds, $now = null ) {
		if ( '' === $file_path || ! is_file( $file_path ) || $ttl_seconds <= 0 ) {
			return true;
		}

		$mtime = filemtime( $file_path );
		if ( false === $mtime ) {
			return true;
		}

		$current = null === $now ? time() : (int) $now;

		return ( $current - $mtime ) >= $ttl_seconds;
	}

	/**
	 * Sanitize an HTTP host header safely for use as a directory name.
	 *
	 * @param string $host Raw host string.
	 * @return string
	 */
	private function sanitize_host( $host ) {
		$host = strtolower( trim( (string) $host ) );
		$host = preg_replace( '/:\d+$/', '', $host );
		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		return 1 === preg_match( '/^[a-z0-9.\-]+$/', $host ) && false === strpos( $host, '..' )
			? $host
			: '';
	}

	/**
	 * Sanitize a URI path to prevent directory traversal and invalid segments.
	 *
	 * @param string $request_uri Raw request URI.
	 * @return string Normalized relative path without leading/trailing slashes.
	 */
	private function sanitize_uri_path( $request_uri ) {
		$pos  = strpos( (string) $request_uri, '?' );
		$path = false === $pos ? (string) $request_uri : substr( (string) $request_uri, 0, $pos );
		$path = str_replace( array( '\\', "\0" ), '', rawurldecode( $path ) );

		$segments = explode( '/', $path );
		$clean    = array();

		foreach ( $segments as $segment ) {
			$segment = trim( $segment );
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				continue;
			}
			$sanitized = preg_replace( '/[^A-Za-z0-9._\-\p{L}]/u', '-', $segment );
			if ( is_string( $sanitized ) && '' !== $sanitized ) {
				$clean[] = $sanitized;
			}
		}

		return implode( '/', $clean );
	}
}
