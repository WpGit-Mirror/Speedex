<?php
/**
 * Core plugin bootstrap class.
 *
 * @package Speedex
 */

namespace Speedex;

use Speedex\Admin\AdminBar;
use Speedex\Admin\AdminPage;
use Speedex\Admin\ConflictNotice;
use Speedex\Cli\SpeedexCommand;
use Speedex\Media\ImageConverter;
use Speedex\PageCache\Installer;
use Speedex\PageCache\PageCacheManager;
use Speedex\Server\HtaccessManager;
use Speedex\Server\LiteSpeedHeaders;
use Speedex\Server\ServerDetector;
use Speedex\Tools\Tweaks;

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
	 * LiteSpeed header manager.
	 *
	 * @var LiteSpeedHeaders|null
	 */
	private $litespeed = null;

	/**
	 * Page cache lifecycle manager.
	 *
	 * @var PageCacheManager|null
	 */
	private $page_cache = null;

	/**
	 * Local WebP/AVIF image converter.
	 *
	 * @var ImageConverter|null
	 */
	private $image_converter = null;

	/**
	 * WordPress bloat-control tweaks manager.
	 *
	 * @var Tweaks|null
	 */
	private $tweaks = null;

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

		// Emit native LiteSpeed cache headers on front-end requests when active.
		add_action( 'send_headers', array( $this, 'maybe_send_litespeed_headers' ), 5 );

		// Register page cache lifecycle, automatic purge, and preload hooks.
		$this->page_cache()->register_hooks();

		// Register automatic WebP/AVIF conversion hook on media uploads when enabled.
		$this->image_converter()->register_hooks();

		// Register optional WordPress bloat-control tweaks.
		$this->tweaks()->register_hooks();

		// Register WP-CLI commands only when running under WP-CLI.
		SpeedexCommand::register();

		// Register admin bar quick menu, conflict notice, and dashboard settings panel.
		( new AdminBar() )->register_hooks();
		if ( is_admin() ) {
			( new ConflictNotice() )->register_hooks();
			( new AdminPage( $this->settings() ) )->register_hooks();
		}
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
	 * Retrieve the LiteSpeedHeaders instance.
	 *
	 * @return LiteSpeedHeaders
	 */
	public function litespeed() {
		if ( null === $this->litespeed ) {
			$this->litespeed = new LiteSpeedHeaders();
		}

		return $this->litespeed;
	}

	/**
	 * Retrieve the PageCacheManager instance.
	 *
	 * @return PageCacheManager
	 */
	public function page_cache() {
		if ( null === $this->page_cache ) {
			$this->page_cache = new PageCacheManager( $this->settings() );
		}

		return $this->page_cache;
	}

	/**
	 * Retrieve the ImageConverter instance.
	 *
	 * @return ImageConverter
	 */
	public function image_converter() {
		if ( null === $this->image_converter ) {
			$this->image_converter = new ImageConverter( $this->settings() );
		}

		return $this->image_converter;
	}

	/**
	 * Retrieve the Tweaks instance.
	 *
	 * @return Tweaks
	 */
	public function tweaks() {
		if ( null === $this->tweaks ) {
			$this->tweaks = new Tweaks( $this->settings() );
		}

		return $this->tweaks;
	}

	/**
	 * Emit native LiteSpeed cache headers when page cache and LiteSpeed mode are active.
	 *
	 * @return void
	 */
	public function maybe_send_litespeed_headers() {
		if ( is_admin() || ! $this->litespeed()->is_active( $this->server(), $this->settings() ) ) {
			return;
		}

		$is_logged_in = is_user_logged_in();
		$cacheable    = ! $is_logged_in || (bool) $this->settings()->get( 'cache_logged_in', false );
		$ttl_hours    = (int) $this->settings()->get( 'cache_lifespan', 10 );
		$ttl_seconds  = max( 60, $ttl_hours * 3600 );

		$tags = array( 'all' );
		if ( is_front_page() ) {
			$tags[] = 'front';
		} elseif ( is_singular() ) {
			$post_id = get_queried_object_id();
			if ( $post_id > 0 ) {
				$tags[] = 'post_' . $post_id;
			}
		}

		$headers = $this->litespeed()->get_response_headers(
			array(
				'cacheable'   => $cacheable,
				'ttl_seconds' => $ttl_seconds,
				'is_public'   => ! $is_logged_in,
				'tags'        => $tags,
			)
		);

		$this->litespeed()->emit_headers( $headers );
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

		// Re-sync drop-in and WP_CACHE when reactivating a site with page_cache already enabled.
		if ( $settings->get( 'page_cache', false ) && defined( 'WP_CONTENT_DIR' ) && defined( 'SPEEDEX_CACHE_DIR' ) ) {
			$installer = new Installer();
			$ttl       = max( 1, (int) $settings->get( 'cache_lifespan', 1 ) ) * 3600;
			$pg_params = $settings->get( 'cache_pagination_params', null );
			$installer->install( trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php', SPEEDEX_CACHE_DIR, $ttl, false, is_array( $pg_params ) ? $pg_params : null );
			$installer->enable_wp_cache();
		}
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		$cron_hooks = array(
			'speedex_preload_cron',
			'speedex_preload_sweep_cron',
			'speedex_db_cleanup_cron',
			'speedex_cache_purge_expired_cron',
		);

		foreach ( $cron_hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		// Safely remove only Speedex rules from .htaccess and drop-in when present.
		if ( defined( 'ABSPATH' ) ) {
			$htaccess = new HtaccessManager();
			$htaccess->remove( trailingslashit( ABSPATH ) . '.htaccess' );
		}

		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$installer = new Installer();
			$installer->uninstall( trailingslashit( WP_CONTENT_DIR ) . 'advanced-cache.php' );
			$installer->disable_wp_cache();
		}
	}
}
