<?php
/**
 * Smart cache invalidation and purging coordinator.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Purges full site cache or targeted URL variants safely via WP_Filesystem.
 */
final class Purge {

	/**
	 * Page file resolver instance.
	 *
	 * @var PageFile
	 */
	private $page_file;

	/**
	 * Constructor.
	 *
	 * @param PageFile|null $page_file Optional PageFile resolver.
	 */
	public function __construct( PageFile $page_file = null ) {
		$this->page_file = null === $page_file ? new PageFile() : $page_file;
	}

	/**
	 * Remove all cached files inside the Speedex cache directory.
	 *
	 * @param string $cache_dir Base cache directory (e.g. SPEEDEX_CACHE_DIR).
	 * @return bool True on success, false on failure.
	 */
	public function purge_all( $cache_dir ) {
		$cache_dir = rtrim( str_replace( '\\', '/', (string) $cache_dir ), '/' );
		if ( '' === $cache_dir ) {
			return false;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem || ! $filesystem->is_dir( $cache_dir ) ) {
			return false;
		}

		return (bool) $filesystem->rmdir( $cache_dir, true );
	}

	/**
	 * Remove desktop/mobile and HTTP/HTTPS cached variants for a specific URL.
	 *
	 * @param string $base_dir    Base cache directory.
	 * @param string $host        Site host name.
	 * @param string $request_uri Request URI path.
	 * @return int Number of deleted files.
	 */
	public function purge_url( $base_dir, $host, $request_uri ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return 0;
		}

		$deleted = 0;
		foreach ( array( true, false ) as $is_ssl ) {
			foreach ( array( false, true ) as $is_mobile ) {
				$path = $this->page_file->path_for_request( $base_dir, $host, $request_uri, $is_mobile, $is_ssl );
				if ( '' === $path ) {
					continue;
				}
				foreach ( array( $path, $path . '.gz', $path . '.br' ) as $candidate ) {
					if ( $filesystem->exists( $candidate ) && $filesystem->delete( $candidate ) ) {
						++$deleted;
					}
				}
			}
		}

		return $deleted;
	}

	/**
	 * Safely resolve the absolute cache directory corresponding to a URL prefix (wildcard purge).
	 * Pure method suitable for standalone unit testing.
	 *
	 * @param string $base_dir    Base cache directory.
	 * @param string $host        Site host name.
	 * @param string $path_prefix URL path prefix (without trailing wildcard).
	 * @param bool   $is_ssl      Whether to target HTTPS cache tree.
	 * @return string Absolute directory path or empty string when invalid/unsafe.
	 */
	public function resolve_prefix_dir( $base_dir, $host, $path_prefix, $is_ssl = true ) {
		$base = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );
		if ( '' === $base ) {
			return '';
		}

		$clean_host = strtolower( (string) preg_replace( '/:\d+$/', '', trim( (string) $host ) ) );
		if ( '' === $clean_host || 1 !== preg_match( '/^[a-z0-9.\-]+$/', $clean_host ) || false !== strpos( $clean_host, '..' ) ) {
			return '';
		}

		$clean_path = str_replace( array( '\\', "\0" ), '', rawurldecode( (string) $path_prefix ) );
		$clean_path = trim( $clean_path, '/' );
		if ( false !== strpos( $clean_path, '..' ) ) {
			return '';
		}

		$segments = array();
		if ( '' !== $clean_path ) {
			foreach ( explode( '/', $clean_path ) as $seg ) {
				$seg = trim( $seg );
				if ( '' === $seg || '.' === $seg || '..' === $seg ) {
					continue;
				}
				$segments[] = $seg;
			}
		}

		$scheme = $is_ssl ? 'https' : 'http';
		$dir    = $base . '/pages/' . $scheme . '/' . $clean_host;
		if ( ! empty( $segments ) ) {
			$dir .= '/' . implode( '/', $segments );
		}

		return $dir;
	}

	/**
	 * Remove all cached pages under a URL path prefix (both HTTP and HTTPS trees).
	 *
	 * @param string $base_dir    Base cache directory.
	 * @param string $host        Site host name.
	 * @param string $path_prefix URL path prefix (without trailing '*').
	 * @return int Number of purged cache subtrees.
	 */
	public function purge_prefix( $base_dir, $host, $path_prefix ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return 0;
		}

		$purged = 0;
		foreach ( array( true, false ) as $is_ssl ) {
			$dir = $this->resolve_prefix_dir( $base_dir, $host, $path_prefix, $is_ssl );
			if ( '' !== $dir && $filesystem->is_dir( $dir ) && $filesystem->rmdir( $dir, true ) ) {
				++$purged;
			}
		}

		return $purged;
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
