<?php
/**
 * WP-CLI commands for Speedex (`wp speedex`).
 *
 * @package Speedex
 */

namespace Speedex\Cli;

use Speedex\PageCache\Preload;
use Speedex\Plugin;
use Speedex\Tools\DatabaseOptimizer;
use Speedex\Tools\ObjectCacheStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides CLI commands for cache purging, preloading, status reporting, and DB maintenance.
 */
final class SpeedexCommand {

	/**
	 * Register `wp speedex` command when running inside WP-CLI.
	 *
	 * @return void
	 */
	public static function register() {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
			\WP_CLI::add_command( 'speedex', __CLASS__ );
		}
	}

	/**
	 * Purge all Speedex cached pages.
	 *
	 * ## EXAMPLES
	 *
	 *     wp speedex purge
	 *
	 * @return void
	 */
	public function purge() {
		$ok = Plugin::instance()->page_cache()->purge_all();
		if ( $ok ) {
			\WP_CLI::success( __( 'Speedex page cache purged.', 'speedex' ) );
		} else {
			\WP_CLI::log( __( 'Speedex page cache directory was already empty.', 'speedex' ) );
		}
	}

	/**
	 * Warm public pages in a bounded batch.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Maximum number of URLs to preload (1-50).
	 * ---
	 * default: 10
	 * ---
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative flags.
	 * @return void
	 */
	public function preload( $args, $assoc_args ) {
		$limit   = isset( $assoc_args['limit'] ) ? max( 1, min( 50, (int) $assoc_args['limit'] ) ) : Preload::DEFAULT_BATCH_SIZE;
		$preload = new Preload();
		$result  = $preload->run_batch( $limit );

		\WP_CLI::success(
			sprintf(
				/* translators: 1: Succeeded URLs count, 2: Attempted URLs count. */
				__( 'Preloaded %1$d of %2$d URLs.', 'speedex' ),
				(int) $result['succeeded'],
				(int) $result['attempted']
			)
		);
	}

	/**
	 * Display detected web server, cache mode, and object cache status.
	 *
	 * @return void
	 */
	public function status() {
		$plugin = Plugin::instance();
		$env    = $plugin->server()->get_environment_info();
		$mode   = $plugin->server()->resolve_mode( (string) $plugin->settings()->get( 'server_mode', 'auto' ) );
		$oc     = ( new ObjectCacheStatus( $plugin->server() ) )->get_report();

		\WP_CLI::log( 'Speedex Version: ' . SPEEDEX_VERSION );
		\WP_CLI::log( 'Server: ' . $env['server_label'] );
		\WP_CLI::log( 'Effective Mode: ' . $mode );
		\WP_CLI::log( 'PHP Version: ' . $env['php_version'] );
		\WP_CLI::log( 'WP_CACHE: ' . ( $env['wp_cache'] ? 'enabled' : 'disabled' ) );
		\WP_CLI::log( 'Object Cache: ' . $oc['status_label'] . ' (recommended: ' . $oc['recommended'] . ')' );
	}

	/**
	 * Show database cleanup summary or execute enabled scheduled cleanup tasks.
	 *
	 * ## OPTIONS
	 *
	 * [--clean]
	 * : Run enabled database cleanup tasks.
	 *
	 * @param array<int, string>    $args       Positional arguments.
	 * @param array<string, string> $assoc_args Associative flags.
	 * @return void
	 */
	public function db( $args, $assoc_args ) {
		$settings  = Plugin::instance()->settings();
		$optimizer = new DatabaseOptimizer( null, $settings );

		if ( isset( $assoc_args['clean'] ) ) {
			$stats = $optimizer->run_scheduled_cleanup();
			\WP_CLI::success( 'Database cleanup completed: ' . wp_json_encode( $stats ) );
			return;
		}

		$summary = $optimizer->get_summary( (int) $settings->get( 'db_keep_revisions', 0 ) );
		\WP_CLI::log( wp_json_encode( $summary ) );
	}
}
