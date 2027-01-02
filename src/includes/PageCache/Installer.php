<?php
/**
 * Safe installer and uninstaller for the advanced-cache.php drop-in.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, verifies, and safely removes only Speedex-owned advanced-cache.php drop-ins.
 */
final class Installer {

	/**
	 * Unique ownership marker stored inside the generated drop-in file.
	 */
	const MARKER = '/* SPEEDEX_ADVANCED_CACHE_DROPIN */';

	/**
	 * Unique ownership marker appended to Speedex-managed WP_CACHE lines in wp-config.php.
	 */
	const WP_CACHE_MARKER = '/* Added by Speedex */';

	/**
	 * Check whether existing drop-in content belongs to Speedex.
	 *
	 * @param string $content File contents.
	 * @return bool
	 */
	public function is_speedex_dropin( $content ) {
		return false !== strpos( (string) $content, self::MARKER );
	}

	/**
	 * Generate the standalone advanced-cache.php drop-in source code.
	 *
	 * @param string                  $base_dir          Base Speedex cache directory path.
	 * @param int                     $ttl_seconds       Default cache TTL in seconds.
	 * @param array<int, string>|null $pagination_params Optional allowed pagination parameter names.
	 * @return string
	 */
	public function build_dropin( $base_dir, $ttl_seconds = 36000, array $pagination_params = null ) {
		$clean_base = rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' );
		$safe_base  = "'" . addcslashes( $clean_base, "\\'" ) . "'";
		$safe_ttl   = max( 60, (int) $ttl_seconds );
		$marker     = self::MARKER;
		$pg_raw     = null === $pagination_params ? array( 'pg', 'page', 'paged', 'product-page', 'cpage' ) : $pagination_params;
		$pg_clean   = array();
		foreach ( $pg_raw as $pg_item ) {
			$pg_name = strtolower( trim( (string) $pg_item ) );
			if ( '' !== $pg_name && 1 === preg_match( '/^[a-z0-9_\-]+$/', $pg_name ) && ! in_array( $pg_name, $pg_clean, true ) ) {
				$pg_clean[] = "'" . $pg_name . "'";
			}
		}
		$pg_literal = 'array( ' . implode( ', ', $pg_clean ) . ' )';

		$lines = array(
			'<?php',
			$marker,
			"if ( ! defined( 'ABSPATH' ) ) {",
			"\texit;",
			'}',
			'',
			"if ( ! isset( \$_SERVER['REQUEST_METHOD'] ) || 'GET' !== \$_SERVER['REQUEST_METHOD'] ) {",
			"\treturn;",
			'}',
			'',
			"// Always bypass cache when background preload requests a fresh replacement.",
			"if ( ! empty( \$_SERVER['HTTP_X_SPEEDEX_PRELOAD'] ) && '1' === (string) \$_SERVER['HTTP_X_SPEEDEX_PRELOAD'] ) {",
			"\treturn;",
			'}',
			'',
			"\$speedex_page_token = '';",
			'if ( ! empty( $_GET ) ) {',
			"\t\$speedex_allowed_pg = {$pg_literal};",
			"\t\$speedex_pg_parts   = array();",
			"\t\$speedex_get_sorted = \$_GET;",
			"\tksort( \$speedex_get_sorted );",
			"\tforeach ( \$speedex_get_sorted as \$speedex_gk => \$speedex_gv ) {",
			"\t\t\$speedex_lk = strtolower( (string) \$speedex_gk );",
			"\t\tif ( ! in_array( \$speedex_lk, \$speedex_allowed_pg, true ) || ! is_scalar( \$speedex_gv ) || 1 !== preg_match( '/^[1-9][0-9]{0,3}$/', (string) \$speedex_gv ) ) {",
			"\t\t\treturn;",
			"\t\t}",
			"\t\t\$speedex_pg_parts[] = \$speedex_lk . '-' . (string) \$speedex_gv;",
			"\t}",
			"\t\$speedex_page_token = empty( \$speedex_pg_parts ) ? '' : '__q-' . implode( '-', \$speedex_pg_parts );",
			'}',
			'',
			'if ( isset( $_COOKIE ) && is_array( $_COOKIE ) ) {',
			"\tforeach ( array_keys( \$_COOKIE ) as \$speedex_cookie ) {",
			"\t\tif (",
			"\t\t\t0 === strpos( \$speedex_cookie, 'wordpress_logged_in_' ) ||",
			"\t\t\t0 === strpos( \$speedex_cookie, 'comment_author_' ) ||",
			"\t\t\t0 === strpos( \$speedex_cookie, 'wp-postpass_' ) ||",
			"\t\t\t0 === strpos( \$speedex_cookie, 'woocommerce_items_in_cart' ) ||",
			"\t\t\t0 === strpos( \$speedex_cookie, 'woocommerce_cart_hash' ) ||",
			"\t\t\t0 === strpos( \$speedex_cookie, 'wp_woocommerce_session_' )",
			"\t\t) {",
			"\t\t\treturn;",
			"\t\t}",
			"\t}",
			'}',
			'',
			"\$speedex_uri = isset( \$_SERVER['REQUEST_URI'] ) ? (string) \$_SERVER['REQUEST_URI'] : '/';",
			"if ( 1 === preg_match( '#^/(wp-admin|wp-login\\.php|wp-cron\\.php|xmlrpc\\.php|wp-json)#i', \$speedex_uri ) ) {",
			"\treturn;",
			'}',
			'',
			"\$speedex_host = isset( \$_SERVER['HTTP_HOST'] ) ? strtolower( (string) preg_replace( '/:\\d+$/', '', \$_SERVER['HTTP_HOST'] ) ) : '';",
			"if ( '' === \$speedex_host || 1 !== preg_match( '/^[a-z0-9.\\-]+$/', \$speedex_host ) || false !== strpos( \$speedex_host, '..' ) ) {",
			"\treturn;",
			'}',
			'',
			"\$speedex_scheme = ( ! empty( \$_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) \$_SERVER['HTTPS'] ) ) ? 'https' : 'http';",
			"\$speedex_ua     = isset( \$_SERVER['HTTP_USER_AGENT'] ) ? (string) \$_SERVER['HTTP_USER_AGENT'] : '';",
			"\$speedex_mobile = 1 === preg_match( '/Mobile|Android|Silk\\/|Kindle|BlackBerry|Opera Mini|Opera Mobi|iPhone|iPod/i', \$speedex_ua );",
			"\$speedex_file   = \$speedex_mobile ? 'index-mobile.html' : 'index.html';",
			'',
			"\$speedex_uri_path = ( false === strpos( \$speedex_uri, '?' ) ) ? \$speedex_uri : substr( \$speedex_uri, 0, strpos( \$speedex_uri, '?' ) );",
			"\$speedex_path = trim( str_replace( array( '\\\\', \"\\0\" ), '', rawurldecode( \$speedex_uri_path ) ), '/' );",
			"if ( false !== strpos( \$speedex_path, '..' ) ) {",
			"\treturn;",
			'}',
			'',
			"\$speedex_rel = ( '' === \$speedex_path ? '' : \$speedex_path . '/' ) . ( '' === \$speedex_page_token ? '' : \$speedex_page_token . '/' );",
			"\$speedex_target = {$safe_base} . '/pages/' . \$speedex_scheme . '/' . \$speedex_host . '/' . \$speedex_rel . \$speedex_file;",
			'if ( ! is_file( $speedex_target ) || ! is_readable( $speedex_target ) ) {',
			"\treturn;",
			'}',
			'',
			"// Stale-While-Revalidate: never drop/block expired cache files for visitors; preload replaces them in background.",
			"// For expired paginated pages (__q-*), hand off once to PageCacheManager so it queues that single URL for background refresh while still serving STALE immediately.",
			'$speedex_mtime = filemtime( $speedex_target );',
			"\$speedex_state = ( false !== \$speedex_mtime && ( time() - \$speedex_mtime ) < {$safe_ttl} ) ? 'HIT' : 'STALE';",
			"if ( 'STALE' === \$speedex_state && '' !== \$speedex_page_token ) {",
			"\treturn;",
			'}',
			'',
			'if ( ! headers_sent() ) {',
			"\theader( 'Content-Type: text/html; charset=UTF-8' );",
			"\theader( 'X-Speedex-Cache: ' . \$speedex_state );",
			'}',
			'',
			"\$speedex_accept   = isset( \$_SERVER['HTTP_ACCEPT_ENCODING'] ) ? (string) \$_SERVER['HTTP_ACCEPT_ENCODING'] : '';",
			"\$speedex_zlib     = strtolower( trim( (string) ini_get( 'zlib.output_compression' ) ) );",
			"\$speedex_zlib_on  = ( '' !== \$speedex_zlib && '0' !== \$speedex_zlib && 'off' !== \$speedex_zlib );",
			"\$speedex_handlers = function_exists( 'ob_list_handlers' ) ? ob_list_handlers() : array();",
			"\$speedex_ob_gz    = is_array( \$speedex_handlers ) && in_array( 'ob_gzhandler', \$speedex_handlers, true );",
			"if ( ! headers_sent() && ! \$speedex_zlib_on && ! \$speedex_ob_gz ) {",
			"\tif ( false !== stripos( \$speedex_accept, 'br' ) && is_file( \$speedex_target . '.br' ) && is_readable( \$speedex_target . '.br' ) ) {",
			"\t\theader( 'Content-Encoding: br' );",
			"\t\theader( 'Vary: Accept-Encoding' );",
			"\t\t\$speedex_br_size = filesize( \$speedex_target . '.br' );",
			"\t\tif ( false !== \$speedex_br_size ) {",
			"\t\t\theader( 'Content-Length: ' . \$speedex_br_size );",
			"\t\t}",
			"\t\treadfile( \$speedex_target . '.br' );",
			"\t\texit;",
			"\t}",
			"\tif ( false !== stripos( \$speedex_accept, 'gzip' ) && is_file( \$speedex_target . '.gz' ) && is_readable( \$speedex_target . '.gz' ) ) {",
			"\t\theader( 'Content-Encoding: gzip' );",
			"\t\theader( 'Vary: Accept-Encoding' );",
			"\t\t\$speedex_gz_size = filesize( \$speedex_target . '.gz' );",
			"\t\tif ( false !== \$speedex_gz_size ) {",
			"\t\t\theader( 'Content-Length: ' . \$speedex_gz_size );",
			"\t\t}",
			"\t\treadfile( \$speedex_target . '.gz' );",
			"\t\texit;",
			"\t}",
			'}',
			'',
			'readfile( $speedex_target );',
			'exit;',
			'',
		);

		return implode( "\n", $lines );
	}

	/**
	 * Install the Speedex drop-in when safe (does not overwrite foreign drop-ins).
	 *
	 * @param string                  $dropin_path       Absolute path to wp-content/advanced-cache.php.
	 * @param string                  $base_dir          Base Speedex cache directory path.
	 * @param int                     $ttl_seconds       Default cache TTL in seconds.
	 * @param bool                    $force_replace     Whether to overwrite a foreign drop-in.
	 * @param array<int, string>|null $pagination_params Optional allowed pagination parameter names.
	 * @return bool True on success, false if refused or write failed.
	 */
	public function install( $dropin_path, $base_dir, $ttl_seconds = 36000, $force_replace = false, array $pagination_params = null ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		if ( ! $force_replace && $filesystem->exists( $dropin_path ) ) {
			$existing = (string) $filesystem->get_contents( $dropin_path );
			if ( ! $this->is_speedex_dropin( $existing ) ) {
				return false;
			}
		}

		$source = $this->build_dropin( $base_dir, $ttl_seconds, $pagination_params );

		return (bool) $filesystem->put_contents( $dropin_path, $source, FS_CHMOD_FILE );
	}

	/**
	 * Remove the drop-in only when it is verified to belong to Speedex.
	 *
	 * @param string $dropin_path Absolute path to wp-content/advanced-cache.php.
	 * @return bool True when deleted or absent, false if foreign or deletion failed.
	 */
	public function uninstall( $dropin_path ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem || ! $filesystem->exists( $dropin_path ) ) {
			return true;
		}

		$existing = (string) $filesystem->get_contents( $dropin_path );
		if ( ! $this->is_speedex_dropin( $existing ) ) {
			return false;
		}

		return (bool) $filesystem->delete( $dropin_path );
	}

	/**
	 * Locate the active wp-config.php file following WordPress core conventions.
	 *
	 * @return string Absolute path or empty string when not found.
	 */
	public function locate_wp_config() {
		if ( ! defined( 'ABSPATH' ) ) {
			return '';
		}

		$primary = trailingslashit( ABSPATH ) . 'wp-config.php';
		if ( is_file( $primary ) ) {
			return $primary;
		}

		$parent = dirname( rtrim( ABSPATH, "/\\" ) );
		if ( is_file( $parent . '/wp-config.php' ) && ! is_file( $parent . '/wp-settings.php' ) ) {
			return $parent . '/wp-config.php';
		}

		return '';
	}

	/**
	 * Safely transform wp-config.php source to ensure WP_CACHE is enabled with a Speedex marker.
	 *
	 * Returns null when WP_CACHE is already enabled (no write needed) or when the file does not start with PHP.
	 *
	 * @param string $content Existing wp-config.php contents.
	 * @return string|null Updated contents, or null when no change is required.
	 */
	public function inject_wp_cache_content( $content ) {
		$content = (string) $content;
		if ( '' === $content || 1 !== preg_match( '/^\s*<\?php\b/i', $content ) ) {
			return null;
		}

		// Strip any orphaned standalone Speedex marker comment left behind by external tools.
		if ( false !== strpos( $content, self::WP_CACHE_MARKER ) ) {
			$cleaned = preg_replace(
				'/^[ \t]*' . preg_quote( self::WP_CACHE_MARKER, '/' ) . '[ \t]*(?:\r\n|\r|\n)?/mi',
				'',
				$content
			);
			if ( is_string( $cleaned ) ) {
				$content = $cleaned;
			}
		}

		// Leave untouched when WP_CACHE is already defined as true (uncommented).
		if ( 1 === preg_match( '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)\s*;/mi', $content ) ) {
			return null;
		}

		$line = "define( 'WP_CACHE', true ); " . self::WP_CACHE_MARKER;

		// Flip an existing uncommented WP_CACHE => false line to true and mark it.
		$replaced_count = 0;
		$updated        = preg_replace(
			'/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*false\s*\)\s*;[^\r\n]*/mi',
			$line,
			$content,
			1,
			$replaced_count
		);
		if ( $replaced_count > 0 && is_string( $updated ) ) {
			return $updated;
		}

		// Insert right after the opening <?php tag.
		$inserted = preg_replace(
			'/^(\s*<\?php\b[^\r\n]*(?:\r\n|\r|\n)?)/i',
			"$1" . $line . "\n",
			$content,
			1
		);

		return is_string( $inserted ) && $inserted !== $content ? $inserted : null;
	}

	/**
	 * Safely remove only the Speedex-owned WP_CACHE line from wp-config.php contents.
	 *
	 * @param string $content Existing wp-config.php contents.
	 * @return string|null Updated contents, or null when no Speedex line is present.
	 */
	public function remove_wp_cache_content( $content ) {
		$content = (string) $content;
		if ( false === strpos( $content, self::WP_CACHE_MARKER ) ) {
			return null;
		}

		$pattern = '/^[ \t]*(?:define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)\s*;\s*)?' . preg_quote( self::WP_CACHE_MARKER, '/' ) . '[ \t]*(?:\r\n|\r|\n)?/mi';
		$updated = preg_replace( $pattern, '', $content );

		return is_string( $updated ) && $updated !== $content ? $updated : null;
	}

	/**
	 * Automatically enable WP_CACHE in wp-config.php using WP_Filesystem.
	 *
	 * @param string $config_path Optional explicit wp-config.php path.
	 * @return bool True when enabled or already active, false if unable to write.
	 */
	public function enable_wp_cache( $config_path = '' ) {
		$target = '' !== $config_path ? (string) $config_path : $this->locate_wp_config();
		if ( '' === $target ) {
			return false;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem || ! $filesystem->exists( $target ) ) {
			return false;
		}

		$existing = (string) $filesystem->get_contents( $target );
		$updated  = $this->inject_wp_cache_content( $existing );
		if ( null === $updated ) {
			return 1 === preg_match( '/^[ \t]*define\s*\(\s*[\'"]WP_CACHE[\'"]\s*,\s*true\s*\)\s*;/mi', $existing );
		}

		return (bool) $filesystem->put_contents( $target, $updated, FS_CHMOD_FILE );
	}

	/**
	 * Safely remove only Speedex's WP_CACHE line from wp-config.php using WP_Filesystem.
	 *
	 * @param string $config_path Optional explicit wp-config.php path.
	 * @return bool True when cleaned or not owned by Speedex.
	 */
	public function disable_wp_cache( $config_path = '' ) {
		$target = '' !== $config_path ? (string) $config_path : $this->locate_wp_config();
		if ( '' === $target ) {
			return true;
		}

		$filesystem = $this->get_filesystem();
		if ( null === $filesystem || ! $filesystem->exists( $target ) ) {
			return true;
		}

		$existing = (string) $filesystem->get_contents( $target );
		$updated  = $this->remove_wp_cache_content( $existing );
		if ( null === $updated ) {
			return true;
		}

		return (bool) $filesystem->put_contents( $target, $updated, FS_CHMOD_FILE );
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
