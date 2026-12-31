<?php
/**
 * Disk storage handler for cached HTML pages and Gzip variants.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persists and retrieves cached page files safely via WP_Filesystem.
 */
final class Store {

	/**
	 * Write a cached HTML page and an optional pre-compressed .gz sibling.
	 *
	 * @param string $file_path  Absolute destination path.
	 * @param string $html       Rendered HTML output.
	 * @param bool   $write_gzip Whether to write a .gz compressed copy.
	 * @return bool True when written successfully, false otherwise.
	 */
	public function save( $file_path, $html, $write_gzip = true ) {
		if ( '' === $file_path || '' === $html ) {
			return false;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		$dir = dirname( $file_path );
		if ( ! $filesystem->is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$written = (bool) $filesystem->put_contents( $file_path, $html, FS_CHMOD_FILE );
		if ( $written && $write_gzip ) {
			if ( function_exists( 'brotli_compress' ) ) {
				$br_compressed = brotli_compress( $html, 5 );
				if ( is_string( $br_compressed ) && '' !== $br_compressed ) {
					$filesystem->put_contents( $file_path . '.br', $br_compressed, FS_CHMOD_FILE );
				}
			}
			if ( function_exists( 'gzencode' ) ) {
				$compressed = gzencode( $html, 6 );
				if ( false !== $compressed ) {
					$filesystem->put_contents( $file_path . '.gz', $compressed, FS_CHMOD_FILE );
				}
			}
		}

		return $written;
	}

	/**
	 * Read a cached HTML file when available.
	 *
	 * @param string $file_path Absolute cache file path.
	 * @return string|null Cached HTML contents or null when missing.
	 */
	public function read( $file_path ) {
		if ( '' === $file_path || ! is_readable( $file_path ) ) {
			return null;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return null;
		}

		$content = $filesystem->get_contents( $file_path );

		return is_string( $content ) ? $content : null;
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
