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
	 * @param string $base_dir    Base Speedex cache directory path.
	 * @param int    $ttl_seconds Default cache TTL in seconds.
	 * @return string
	 */
	public function build_dropin( $base_dir, $ttl_seconds = 36000 ) {
		$safe_base = var_export( rtrim( str_replace( '\\', '/', (string) $base_dir ), '/' ), true );
		$safe_ttl  = max( 60, (int) $ttl_seconds );
		$marker    = self::MARKER;

		return <<<PHP
<?php
{$marker}
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! isset( \$_SERVER['REQUEST_METHOD'] ) || 'GET' !== \$_SERVER['REQUEST_METHOD'] ) {
	return;
}

if ( ! empty( \$_GET ) ) {
	return;
}

if ( isset( \$_COOKIE ) && is_array( \$_COOKIE ) ) {
	foreach ( array_keys( \$_COOKIE ) as \$speedex_cookie ) {
		if (
			0 === strpos( \$speedex_cookie, 'wordpress_logged_in_' ) ||
			0 === strpos( \$speedex_cookie, 'comment_author_' ) ||
			0 === strpos( \$speedex_cookie, 'wp-postpass_' ) ||
			0 === strpos( \$speedex_cookie, 'woocommerce_items_in_cart' ) ||
			0 === strpos( \$speedex_cookie, 'woocommerce_cart_hash' ) ||
			0 === strpos( \$speedex_cookie, 'wp_woocommerce_session_' )
		) {
			return;
		}
	}
}

\$speedex_uri = isset( \$_SERVER['REQUEST_URI'] ) ? (string) \$_SERVER['REQUEST_URI'] : '/';
if ( 1 === preg_match( '#^/(wp-admin|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-json)#i', \$speedex_uri ) ) {
	return;
}

\$speedex_host = isset( \$_SERVER['HTTP_HOST'] ) ? strtolower( (string) preg_replace( '/:\d+$/', '', \$_SERVER['HTTP_HOST'] ) ) : '';
if ( '' === \$speedex_host || 1 !== preg_match( '/^[a-z0-9.\-]+$/', \$speedex_host ) || false !== strpos( \$speedex_host, '..' ) ) {
	return;
}

\$speedex_scheme = ( ! empty( \$_SERVER['HTTPS'] ) && 'off' !== strtolower( (string) \$_SERVER['HTTPS'] ) ) ? 'https' : 'http';
\$speedex_ua     = isset( \$_SERVER['HTTP_USER_AGENT'] ) ? (string) \$_SERVER['HTTP_USER_AGENT'] : '';
\$speedex_mobile = 1 === preg_match( '/Mobile|Android|Silk\/|Kindle|BlackBerry|Opera Mini|Opera Mobi|iPhone|iPod/i', \$speedex_ua );
\$speedex_file   = \$speedex_mobile ? 'index-mobile.html' : 'index.html';

\$speedex_path = trim( str_replace( array( '\\\\', "\0" ), '', rawurldecode( \$speedex_uri ) ), '/' );
if ( false !== strpos( \$speedex_path, '..' ) ) {
	return;
}

\$speedex_target = {$safe_base} . '/pages/' . \$speedex_scheme . '/' . \$speedex_host . '/' . ( '' === \$speedex_path ? '' : \$speedex_path . '/' ) . \$speedex_file;
if ( ! is_file( \$speedex_target ) || ! is_readable( \$speedex_target ) ) {
	return;
}

\$speedex_mtime = filemtime( \$speedex_target );
if ( false === \$speedex_mtime || ( time() - \$speedex_mtime ) >= {$safe_ttl} ) {
	return;
}

if ( ! headers_sent() ) {
	header( 'Content-Type: text/html; charset=UTF-8' );
	header( 'X-Speedex-Cache: HIT' );
}

\$speedex_accept = isset( \$_SERVER['HTTP_ACCEPT_ENCODING'] ) ? (string) \$_SERVER['HTTP_ACCEPT_ENCODING'] : '';
if ( false !== stripos( \$speedex_accept, 'gzip' ) && is_file( \$speedex_target . '.gz' ) && is_readable( \$speedex_target . '.gz' ) ) {
	if ( ! headers_sent() ) {
		header( 'Content-Encoding: gzip' );
		header( 'Vary: Accept-Encoding' );
	}
	readfile( \$speedex_target . '.gz' );
	exit;
}

readfile( \$speedex_target );
exit;

PHP;
	}

	/**
	 * Install the Speedex drop-in when safe (does not overwrite foreign drop-ins).
	 *
	 * @param string $dropin_path Absolute path to wp-content/advanced-cache.php.
	 * @param string $base_dir    Base Speedex cache directory path.
	 * @param int    $ttl_seconds Default cache TTL in seconds.
	 * @return bool True on success, false if refused or write failed.
	 */
	public function install( $dropin_path, $base_dir, $ttl_seconds = 36000 ) {
		$filesystem = $this->get_filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		if ( $filesystem->exists( $dropin_path ) ) {
			$existing = (string) $filesystem->get_contents( $dropin_path );
			if ( ! $this->is_speedex_dropin( $existing ) ) {
				return false;
			}
		}

		$source = $this->build_dropin( $base_dir, $ttl_seconds );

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
