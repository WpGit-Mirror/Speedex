<?php
/**
 * Unified disk cache helper for Speedex optimization artifacts (hints, min, rucss).
 *
 * All subdirectories live cleanly under wp-content/cache/speedex/:
 * - pages/  (full HTML + .gz + .br page cache)
 * - fonts/  (local webfont assets)
 * - hints/  (per-URL LCP/CLS hint metadata JSON)
 * - min/    (minified CSS/JS artifact cache)
 * - rucss/  (pruned CSS artifact cache)
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores and retrieves lightweight optimization artifacts under SPEEDEX_CACHE_DIR.
 */
final class ArtifactCache {

	/**
	 * Allowed cache bucket names under the Speedex cache root.
	 */
	const BUCKETS = array( 'hints', 'min', 'rucss', 'fonts' );

	/**
	 * Resolve the absolute file path for a bucket item.
	 * Pure method suitable for standalone unit testing.
	 *
	 * @param string $base_dir  Base Speedex cache directory.
	 * @param string $bucket    One of 'hints', 'min', 'rucss', 'fonts'.
	 * @param string $key       Arbitrary cache key (hashed via md5).
	 * @param string $extension Safe file extension without dot (e.g. 'json', 'css', 'js').
	 * @return string Empty string if bucket or extension is invalid.
	 */
	public function resolve_path( $base_dir, $bucket, $key, $extension ) {
		$base = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );
		if ( '' === $base || ! in_array( $bucket, self::BUCKETS, true ) ) {
			return '';
		}

		$ext = strtolower( trim( (string) $extension ) );
		if ( 1 !== preg_match( '/^[a-z0-9]{1,8}$/', $ext ) ) {
			return '';
		}

		return $base . '/' . $bucket . '/' . md5( (string) $key ) . '.' . $ext;
	}

	/**
	 * Read a cached artifact string if present and not expired.
	 *
	 * @param string $bucket      Bucket name.
	 * @param string $key         Cache key.
	 * @param string $extension   File extension without dot.
	 * @param int    $ttl_seconds Maximum age in seconds (default 24h).
	 * @return string|null Cached contents or null when missing/expired.
	 */
	public function get( $bucket, $key, $extension, $ttl_seconds = 86400 ) {
		if ( ! defined( 'SPEEDEX_CACHE_DIR' ) ) {
			return null;
		}

		$path = $this->resolve_path( SPEEDEX_CACHE_DIR, $bucket, $key, $extension );
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		$mtime = filemtime( $path );
		if ( false === $mtime || ( $ttl_seconds > 0 && ( time() - $mtime ) >= $ttl_seconds ) ) {
			return null;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return null;
		}

		$content = $filesystem->get_contents( $path );

		return is_string( $content ) ? $content : null;
	}

	/**
	 * Persist an artifact string under wp-content/cache/speedex/<bucket>/.
	 *
	 * @param string $bucket    Bucket name.
	 * @param string $key       Cache key.
	 * @param string $extension File extension without dot.
	 * @param string $content   Artifact contents to store.
	 * @return bool True on success, false on failure.
	 */
	public function set( $bucket, $key, $extension, $content ) {
		if ( ! defined( 'SPEEDEX_CACHE_DIR' ) || ! is_string( $content ) || '' === $content ) {
			return false;
		}

		$path = $this->resolve_path( SPEEDEX_CACHE_DIR, $bucket, $key, $extension );
		if ( '' === $path ) {
			return false;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		$dir = dirname( $path );
		if ( ! $filesystem->is_dir( $dir ) && function_exists( 'wp_mkdir_p' ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		return (bool) $filesystem->put_contents( $path, $content, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );
	}

	/**
	 * Read JSON-decoded hint metadata for a given page key.
	 *
	 * @param string $page_key    Canonical URL or page identifier.
	 * @param int    $ttl_seconds Maximum age in seconds.
	 * @return array<string, mixed>|null
	 */
	public function get_hints( $page_key, $ttl_seconds = 86400 ) {
		$raw = $this->get( 'hints', $page_key, 'json', $ttl_seconds );
		if ( null === $raw ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Persist JSON-encoded LCP/CLS hint metadata for a given page key.
	 *
	 * @param string               $page_key Canonical URL or page identifier.
	 * @param array<string, mixed> $hints    Metadata payload.
	 * @return bool
	 */
	public function set_hints( $page_key, array $hints ) {
		$json = function_exists( 'wp_json_encode' ) ? wp_json_encode( $hints ) : json_encode( $hints ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fallback outside WP bootstrap.

		return is_string( $json ) ? $this->set( 'hints', $page_key, 'json', $json ) : false;
	}

	/**
	 * Initialize and return the WordPress filesystem object.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private function get_filesystem() {
		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			$file_php = ABSPATH . 'wp-admin/includes/file.php';
			if ( is_readable( $file_php ) ) {
				require_once $file_php;
			}
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			return null;
		}

		global $wp_filesystem;
		if ( ! WP_Filesystem() || ! $wp_filesystem ) {
			return null;
		}

		return $wp_filesystem;
	}
}
