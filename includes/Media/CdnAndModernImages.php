<?php
/**
 * Modern image format serving (AVIF/WebP) and optional static asset CDN rewriting.
 *
 * @package Speedex
 */

namespace Speedex\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrites eligible local image URLs to AVIF/WebP siblings and static assets to a pull-zone CDN.
 */
final class CdnAndModernImages {

	/**
	 * Default WordPress directories eligible for CDN URL rewriting.
	 */
	const DEFAULT_CDN_DIRS = array(
		'wp-content/uploads',
		'wp-content/themes',
		'wp-content/plugins',
	);

	/**
	 * Rewrite eligible JPG/JPEG/PNG URLs to existing AVIF or WebP sibling files.
	 *
	 * @param string        $html           HTML markup.
	 * @param callable|null $exists_checker Callback accepting candidate URL and returning bool.
	 * @param string        $accept_header  HTTP Accept header value.
	 * @return string Updated HTML markup.
	 */
	public function rewrite_modern_images( $html, $exists_checker = null, $accept_header = '' ) {
		$html = (string) $html;
		if ( '' === $html || ! is_callable( $exists_checker ) ) {
			return $html;
		}

		$accept_avif = false !== stripos( (string) $accept_header, 'image/avif' );
		$accept_webp = false !== stripos( (string) $accept_header, 'image/webp' );

		if ( ! $accept_avif && ! $accept_webp ) {
			return $html;
		}

		$extensions = array();
		if ( $accept_avif ) {
			$extensions[] = '.avif';
		}
		if ( $accept_webp ) {
			$extensions[] = '.webp';
		}

		$updated = preg_replace_callback(
			'/(https?:\/\/[^\s"\'<>()]+\.(?:jpe?g|png))(\?[^\s"\'<>()]*)?/i',
			static function ( $matches ) use ( $exists_checker, $extensions ) {
				$base_url = $matches[1];
				$query    = isset( $matches[2] ) ? $matches[2] : '';

				foreach ( $extensions as $ext ) {
					$candidate = $base_url . $ext;
					if ( call_user_func( $exists_checker, $candidate ) ) {
						return $candidate . $query;
					}
				}

				return $matches[0];
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Rewrite static asset URLs from the origin site URL to an optional pull-zone CDN URL.
	 *
	 * @param string             $html     HTML markup.
	 * @param string             $site_url Origin site URL (e.g. https://example.com).
	 * @param string             $cdn_url  Pull-zone CDN URL (e.g. https://cdn.example.com).
	 * @param array<int, string> $dirs     Allowed relative directories for rewriting.
	 * @param array<int, string> $excludes Substring exclusions.
	 * @return string Updated HTML markup.
	 */
	public function rewrite_cdn_urls(
		$html,
		$site_url,
		$cdn_url,
		array $dirs = self::DEFAULT_CDN_DIRS,
		array $excludes = array()
	) {
		$html     = (string) $html;
		$site_url = rtrim( trim( (string) $site_url ), '/' );
		$cdn_url  = rtrim( trim( (string) $cdn_url ), '/' );

		if ( '' === $html || '' === $site_url || '' === $cdn_url || $site_url === $cdn_url ) {
			return $html;
		}

		$dir_patterns = array();
		foreach ( $dirs as $dir ) {
			$clean = trim( str_replace( '\\', '/', (string) $dir ), '/ ' );
			if ( '' !== $clean ) {
				$dir_patterns[] = preg_quote( $clean, '#' );
			}
		}

		if ( empty( $dir_patterns ) ) {
			return $html;
		}

		$regex = '#' . preg_quote( $site_url, '#' ) . '/((?:' . implode( '|', $dir_patterns ) . ')/[^\s"\'<>()]+)#i';

		$updated = preg_replace_callback(
			$regex,
			static function ( $matches ) use ( $cdn_url, $excludes ) {
				$full = $matches[0];
				foreach ( $excludes as $pattern ) {
					$pattern = trim( (string) $pattern );
					if ( '' !== $pattern && false !== stripos( $full, $pattern ) ) {
						return $full;
					}
				}

				return $cdn_url . '/' . $matches[1];
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}
}
