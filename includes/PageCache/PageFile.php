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
	 * @param bool   $is_mobile   Whether this variant is for mobile devices.
	 * @param bool   $is_ssl      Whether the request is HTTPS.
	 * @return string Empty string if host or path is invalid.
	 */
	public function path_for_request( $base_dir, $host, $request_uri, $is_mobile = false, $is_ssl = true ) {
		$base_dir = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );
		if ( '' === $base_dir ) {
			return '';
		}

		$safe_host = $this->sanitize_host( $host );
		if ( '' === $safe_host ) {
			return '';
		}

		$safe_path = $this->sanitize_uri_path( $request_uri );
		$scheme    = $is_ssl ? 'https' : 'http';
		$filename  = $is_mobile ? 'index-mobile.html' : 'index.html';

		$relative = '' === $safe_path ? '' : $safe_path . '/';

		return $base_dir . '/pages/' . $scheme . '/' . $safe_host . '/' . $relative . $filename;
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
