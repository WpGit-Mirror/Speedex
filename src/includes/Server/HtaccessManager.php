<?php
/**
 * Atomic Apache .htaccess rules manager for Speedex.
 *
 * @package Speedex
 */

namespace Speedex\Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates, injects, and removes Speedex Apache rules safely inside dedicated markers.
 */
final class HtaccessManager {

	/**
	 * Opening marker comment.
	 */
	const MARKER_START = '# BEGIN Speedex';

	/**
	 * Closing marker comment.
	 */
	const MARKER_END = '# END Speedex';

	/**
	 * Build the complete Speedex Apache rules block wrapped in markers.
	 *
	 * @param array<string, mixed> $options {
	 *     Rule generation options.
	 *
	 *     @type bool   $compression   Enable Gzip/Brotli compression rules. Default false.
	 *     @type bool   $browser_cache Enable static asset browser caching. Default false.
	 *     @type bool   $page_cache    Enable direct static page cache rewrite rules. Default false.
	 *     @type string $cache_rel_dir Cache directory relative to ABSPATH. Default 'wp-content/cache/speedex/pages'.
	 * }
	 * @return string Empty string when no rules are enabled.
	 */
	public function build_block( array $options = array() ) {
		$compression   = ! empty( $options['compression'] );
		$browser_cache = ! empty( $options['browser_cache'] );
		$page_cache    = ! empty( $options['page_cache'] );
		$cache_rel_dir = isset( $options['cache_rel_dir'] ) ? trim( (string) $options['cache_rel_dir'], '/ ' ) : 'wp-content/cache/speedex/pages';

		if ( '' === $cache_rel_dir || 1 !== preg_match( '/^[A-Za-z0-9_\-\/]+$/', $cache_rel_dir ) ) {
			$cache_rel_dir = 'wp-content/cache/speedex/pages';
		}

		$sections = array();

		if ( $compression ) {
			$sections[] = $this->compression_rules();
		}

		if ( $browser_cache ) {
			$sections[] = $this->browser_cache_rules();
		}

		if ( $page_cache ) {
			$sections[] = $this->protect_cache_dirs_rules();
			$sections[] = $this->page_cache_rules( $cache_rel_dir );
		}

		if ( empty( $sections ) ) {
			return '';
		}

		return self::MARKER_START . "\n" . implode( "\n\n", $sections ) . "\n" . self::MARKER_END;
	}

	/**
	 * Safely inject or replace the Speedex block without touching other rules.
	 *
	 * @param string $existing_content Existing .htaccess contents.
	 * @param string $block            New block produced by build_block().
	 * @return string Updated .htaccess contents.
	 */
	public function inject_block( $existing_content, $block ) {
		$existing_content = (string) $existing_content;
		$block            = trim( (string) $block );

		if ( '' === $block ) {
			return $this->remove_block( $existing_content );
		}

		$pattern = $this->marker_pattern();
		if ( 1 === preg_match( $pattern, $existing_content ) ) {
			$updated = preg_replace_callback(
				$pattern,
				static function () use ( $block ) {
					return $block;
				},
				$existing_content,
				1
			);
			return is_string( $updated ) ? $updated : $existing_content;
		}

		$trimmed = ltrim( $existing_content );
		if ( '' === $trimmed ) {
			return $block . "\n";
		}

		return $block . "\n\n" . $trimmed;
	}

	/**
	 * Remove only the Speedex block from .htaccess contents.
	 *
	 * @param string $existing_content Existing .htaccess contents.
	 * @return string Cleaned .htaccess contents.
	 */
	public function remove_block( $existing_content ) {
		$existing_content = (string) $existing_content;
		$cleaned          = preg_replace( $this->marker_pattern( true ), '', $existing_content, 1 );

		if ( ! is_string( $cleaned ) ) {
			return $existing_content;
		}

		return ltrim( preg_replace( "/\n{3,}/", "\n\n", $cleaned ) );
	}

	/**
	 * Apply Speedex rules to an .htaccess file using WP_Filesystem.
	 *
	 * @param string               $htaccess_path Absolute path to .htaccess.
	 * @param array<string, mixed> $options       Rule generation options.
	 * @return bool True on success, false on failure.
	 */
	public function apply( $htaccess_path, array $options ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		$existing = $filesystem->exists( $htaccess_path ) ? (string) $filesystem->get_contents( $htaccess_path ) : '';
		$block    = $this->build_block( $options );
		$updated  = $this->inject_block( $existing, $block );

		if ( $updated === $existing ) {
			return true;
		}

		return (bool) $filesystem->put_contents( $htaccess_path, $updated, FS_CHMOD_FILE );
	}

	/**
	 * Remove Speedex rules from an .htaccess file using WP_Filesystem.
	 *
	 * @param string $htaccess_path Absolute path to .htaccess.
	 * @return bool True on success, false on failure.
	 */
	public function remove( $htaccess_path ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem || ! $filesystem->exists( $htaccess_path ) ) {
			return false;
		}

		$existing = (string) $filesystem->get_contents( $htaccess_path );
		$cleaned  = $this->remove_block( $existing );

		if ( $cleaned === $existing ) {
			return true;
		}

		return (bool) $filesystem->put_contents( $htaccess_path, $cleaned, FS_CHMOD_FILE );
	}

	/**
	 * Block direct browser requests to internal cache directories (pages/ and hints/)
	 * while allowing internal mod_rewrite hits and keeping fonts/ publicly readable.
	 *
	 * @return string
	 */
	private function protect_cache_dirs_rules() {
		return implode(
			"\n",
			array(
				'<IfModule mod_rewrite.c>',
				'RewriteEngine On',
				'RewriteCond %{THE_REQUEST} \s/+wp-content/cache/speedex/(pages|hints)/ [NC]',
				'RewriteRule ^ - [F,L]',
				'</IfModule>',
			)
		);
	}

	/**
	 * Regex matching the delimited Speedex marker block.
	 *
	 * @param bool $include_trailing_newline Whether to consume an optional trailing newline.
	 * @return string
	 */
	private function marker_pattern( $include_trailing_newline = false ) {
		$start  = preg_quote( self::MARKER_START, '/' );
		$end    = preg_quote( self::MARKER_END, '/' );
		$suffix = $include_trailing_newline ? '\r?\n?' : '';

		return '/' . $start . '[\s\S]*?' . $end . $suffix . '/';
	}

	/**
	 * Build Apache Gzip and optional Brotli compression rules.
	 *
	 * @return string
	 */
	private function compression_rules() {
		return implode(
			"\n",
			array(
				'<IfModule mod_deflate.c>',
				'	AddOutputFilterByType DEFLATE text/plain text/html text/xml text/css text/javascript application/javascript application/x-javascript application/json application/xml application/rss+xml image/svg+xml font/ttf font/otf font/woff font/woff2',
				'</IfModule>',
				'<IfModule mod_brotli.c>',
				'	AddOutputFilterByType BROTLI_COMPRESS text/plain text/html text/xml text/css text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml font/ttf font/otf font/woff font/woff2',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'	Header append Vary Accept-Encoding',
				'</IfModule>',
			)
		);
	}

	/**
	 * Build Apache browser cache rules for static assets.
	 *
	 * @return string
	 */
	private function browser_cache_rules() {
		return implode(
			"\n",
			array(
				'<IfModule mod_expires.c>',
				'	ExpiresActive On',
				'	ExpiresByType image/avif "access plus 1 year"',
				'	ExpiresByType image/webp "access plus 1 year"',
				'	ExpiresByType image/jpeg "access plus 1 year"',
				'	ExpiresByType image/png "access plus 1 year"',
				'	ExpiresByType image/gif "access plus 1 year"',
				'	ExpiresByType image/svg+xml "access plus 1 year"',
				'	ExpiresByType image/x-icon "access plus 1 year"',
				'	ExpiresByType font/woff2 "access plus 1 year"',
				'	ExpiresByType font/woff "access plus 1 year"',
				'	ExpiresByType font/ttf "access plus 1 year"',
				'	ExpiresByType font/otf "access plus 1 year"',
				'	ExpiresByType application/font-woff2 "access plus 1 year"',
				'	ExpiresByType application/x-font-ttf "access plus 1 year"',
				'	ExpiresByType text/css "access plus 1 year"',
				'	ExpiresByType text/javascript "access plus 1 year"',
				'	ExpiresByType application/javascript "access plus 1 year"',
				'</IfModule>',
				'<IfModule mod_headers.c>',
				'	<FilesMatch "\.(avif|webp|jpe?g|png|gif|svg|ico|woff2?|ttf|otf|eot)$">',
				'		Header set Cache-Control "public, max-age=31536000, immutable"',
				'	</FilesMatch>',
				'	<FilesMatch "\.(css|js)$">',
				'		Header set Cache-Control "public, max-age=31536000, immutable"',
				'	</FilesMatch>',
				'</IfModule>',
			)
		);
	}

	/**
	 * Build Apache mod_rewrite rules for direct static page cache delivery.
	 *
	 * @param string $cache_rel_dir Relative path to page cache directory.
	 * @return string
	 */
	private function page_cache_rules( $cache_rel_dir ) {
		return implode(
			"\n",
			array(
				'<IfModule mod_rewrite.c>',
				'	RewriteEngine On',
				'	RewriteCond %{REQUEST_METHOD} =GET',
				'	RewriteCond %{QUERY_STRING} =""',
				'	RewriteCond %{REQUEST_URI} !^/(wp-admin|wp-json|xmlrpc\.php|wp-cron\.php|wp-login\.php)',
				'	RewriteCond %{HTTP_COOKIE} !(wordpress_logged_in_|comment_author_|wp-postpass_|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_)',
				'	RewriteCond %{DOCUMENT_ROOT}/' . $cache_rel_dir . '/%{HTTP_HOST}%{REQUEST_URI}/index.html -f',
				'	RewriteRule ^ /' . $cache_rel_dir . '/%{HTTP_HOST}%{REQUEST_URI}/index.html [L]',
				'</IfModule>',
			)
		);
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
