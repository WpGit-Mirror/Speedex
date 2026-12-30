<?php
/**
 * Plugin Name:       Speedex – Cache, Speed & Core Web Vitals
 * Plugin URI:        https://wordpress.org/plugins/speedex/
 * Description:       Fast, free cache and speed plugin for LiteSpeed, Apache & Nginx. Boost Core Web Vitals, WebP/AVIF, lazy load, and database cleanup.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            WpGit.ir
 * Author URI:        https://profiles.wordpress.org/wpgit/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       speedex
 * Domain Path:       /languages
 *
 * @package Speedex
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'SPEEDEX_VERSION' ) ) {
	return;
}

define( 'SPEEDEX_VERSION', '1.0.0' );
define( 'SPEEDEX_FILE', __FILE__ );
define( 'SPEEDEX_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPEEDEX_URL', plugin_dir_url( __FILE__ ) );
define( 'SPEEDEX_BASENAME', plugin_basename( __FILE__ ) );
define( 'SPEEDEX_CACHE_DIR', WP_CONTENT_DIR . '/cache/speedex' );
define( 'SPEEDEX_MIN_PHP', '7.4' );

/**
 * Display an admin notice when PHP version is below the minimum requirement.
 *
 * @return void
 */
function speedex_php_version_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html(
		sprintf(
			/* translators: 1: Required PHP version, 2: Current PHP version. */
			__( 'Speedex requires PHP %1$s or higher. Your server is running PHP %2$s.', 'speedex' ),
			SPEEDEX_MIN_PHP,
			PHP_VERSION
		)
	);
	echo '</p></div>';
}

if ( version_compare( PHP_VERSION, SPEEDEX_MIN_PHP, '<' ) ) {
	add_action( 'admin_notices', 'speedex_php_version_notice' );
	return;
}

spl_autoload_register(
	static function ( $speedex_class ) {
		$speedex_prefix = 'Speedex\\';
		$speedex_length = strlen( $speedex_prefix );

		if ( 0 !== strncmp( $speedex_class, $speedex_prefix, $speedex_length ) ) {
			return;
		}

		$speedex_relative = substr( $speedex_class, $speedex_length );
		$speedex_file     = SPEEDEX_DIR . 'includes/' . str_replace( '\\', '/', $speedex_relative ) . '.php';

		if ( is_readable( $speedex_file ) ) {
			require_once $speedex_file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Speedex\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Speedex\\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Speedex\Plugin::instance()->boot();
	}
);

/**
 * Retrieve a Speedex option value from plugin settings.
 *
 * @param string $key     Setting key name.
 * @param mixed  $default Optional fallback value when the key does not exist.
 * @return mixed
 */
function speedex_get_option( $key, $default = null ) {
	return \Speedex\Plugin::instance()->settings()->get( $key, $default );
}
