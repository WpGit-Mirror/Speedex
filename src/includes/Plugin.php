<?php
/**
 * Core plugin bootstrap class.
 *
 * @package Speedex
 */

namespace Speedex;

use Speedex\Server\ServerDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main Speedex plugin coordinator.
 */
final class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Settings repository.
	 *
	 * @var Settings|null
	 */
	private $settings = null;

	/**
	 * Server detector instance.
	 *
	 * @var ServerDetector|null
	 */
	private $server = null;

	/**
	 * Whether the plugin has already booted.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Return the singleton plugin instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {}

	/**
	 * Boot the plugin hooks and services.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Load translations on init to stay compliant with WordPress 6.7+ JIT rules.
		add_action( 'init', array( $this, 'load_textdomain' ), 0 );
	}

	/**
	 * Load plugin text domain for local translation files.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain(
			'speedex',
			false,
			dirname( SPEEDEX_BASENAME ) . '/languages'
		);
	}

	/**
	 * Retrieve the Settings manager.
	 *
	 * @return Settings
	 */
	public function settings() {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
		}

		return $this->settings;
	}

	/**
	 * Retrieve the ServerDetector instance.
	 *
	 * @return ServerDetector
	 */
	public function server() {
		if ( null === $this->server ) {
			$this->server = new ServerDetector();
		}

		return $this->server;
	}

	/**
	 * Plugin activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		$settings = new Settings();
		$settings->ensure_defaults();
		update_option( Settings::DB_VERSION_OPTION, Settings::DB_VERSION, false );
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		$cron_hooks = array(
			'speedex_preload_cron',
			'speedex_db_cleanup_cron',
			'speedex_cache_purge_expired_cron',
		);

		foreach ( $cron_hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
