<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package Speedex
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'delete_option' ) ) {
	exit;
}

$speedex_options = array(
	'speedex_settings',
	'speedex_db_version',
	'speedex_perf_hints',
	'speedex_cache_samples',
);

foreach ( $speedex_options as $speedex_option ) {
	delete_option( $speedex_option );
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( $speedex_option );
	}
}

$speedex_cron_hooks = array(
	'speedex_preload_cron',
	'speedex_db_cleanup_cron',
	'speedex_cache_purge_expired_cron',
);

foreach ( $speedex_cron_hooks as $speedex_hook ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		wp_clear_scheduled_hook( $speedex_hook );
	}
}

// Clean up Speedex cache directory safely via WP_Filesystem.
$speedex_cache_dir = trailingslashit( WP_CONTENT_DIR ) . 'cache/speedex';
if ( is_dir( $speedex_cache_dir ) ) {
	if ( ! function_exists( 'WP_Filesystem' ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	global $wp_filesystem;
	if ( WP_Filesystem() && $wp_filesystem ) {
		$wp_filesystem->rmdir( $speedex_cache_dir, true );
	}
}
