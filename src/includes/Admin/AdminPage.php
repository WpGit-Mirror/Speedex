<?php
/**
 * WordPress admin dashboard page, menus, AJAX save handler, site check, and sticky side summary UI.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

use Speedex\Plugin;
use Speedex\Server\NginxConfig;
use Speedex\Settings;
use Speedex\Tools\DatabaseBackup;
use Speedex\Tools\DatabaseOptimizer;
use Speedex\Tools\ObjectCacheStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and handles the Speedex administration interface.
 */
final class AdminPage {

	/**
	 * Top-level admin menu slug.
	 */
	const MENU_SLUG = 'speedex';

	/**
	 * Nonce action for saving settings via AJAX.
	 */
	const SAVE_NONCE_ACTION = 'speedex_save_settings';

	/**
	 * Nonce action for cache purging.
	 */
	const PURGE_NONCE_ACTION = 'speedex_purge_cache';

	/**
	 * Nonce action for cache preloading.
	 */
	const PRELOAD_NONCE_ACTION = 'speedex_preload_cache';

	/**
	 * Nonce action for database backup export.
	 */
	const BACKUP_NONCE_ACTION = 'speedex_db_backup';

	/**
	 * Nonce action for applying a one-click optimization preset.
	 */
	const PRESET_NONCE_ACTION = 'speedex_apply_preset';

	/**
	 * Nonce action for selective cache purging.
	 */
	const SELECTIVE_PURGE_NONCE_ACTION = 'speedex_selective_purge';

	/**
	 * Nonce action for database cleanup actions.
	 */
	const DB_CLEAN_NONCE_ACTION = 'speedex_db_clean';

	/**
	 * Nonce action for InnoDB table conversion.
	 */
	const DB_INNODB_NONCE_ACTION = 'speedex_db_innodb';

	/**
	 * Nonce action for importing/migrating settings.
	 */
	const IMPORT_NONCE_ACTION = 'speedex_import_settings';

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Plugin settings.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Register WordPress admin hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_speedex_save_settings', array( $this, 'handle_ajax_save' ) );
		add_action( 'wp_ajax_speedex_site_check', array( $this, 'handle_ajax_site_check' ) );
		add_action( 'wp_ajax_speedex_ajax_purge_cache', array( $this, 'handle_ajax_purge_cache' ) );
		add_action( 'wp_ajax_speedex_ajax_preload_cache', array( $this, 'handle_ajax_preload_cache' ) );
		add_action( 'wp_ajax_speedex_cache_stats', array( $this, 'handle_ajax_cache_stats' ) );
		add_action( 'wp_ajax_speedex_ajax_bulk_convert_images', array( $this, 'handle_ajax_bulk_convert_images' ) );
		add_action( 'wp_ajax_speedex_ajax_bulk_delete_images', array( $this, 'handle_ajax_bulk_delete_images' ) );
		add_action( 'wp_ajax_speedex_ajax_db_clean', array( $this, 'handle_ajax_db_clean' ) );
		add_action( 'wp_ajax_speedex_ajax_db_innodb', array( $this, 'handle_ajax_db_innodb' ) );
		add_action( 'wp_ajax_speedex_ajax_db_orphans', array( $this, 'handle_ajax_db_orphans' ) );
		add_action( 'wp_ajax_speedex_ajax_selective_purge', array( $this, 'handle_ajax_selective_purge' ) );
		add_action( 'wp_ajax_speedex_ajax_import_json', array( $this, 'handle_ajax_import_json' ) );
		add_action( 'wp_ajax_speedex_ajax_migrate_plugin', array( $this, 'handle_ajax_migrate_plugin' ) );
		add_action( 'wp_ajax_speedex_ajax_apply_preset', array( $this, 'handle_ajax_apply_preset' ) );
		add_action( 'wp_ajax_speedex_ajax_reset_settings', array( $this, 'handle_ajax_reset_settings' ) );
		add_action( 'wp_ajax_speedex_ajax_apply_recommendations', array( $this, 'handle_ajax_apply_recommendations' ) );
		add_action( 'admin_post_speedex_purge_cache', array( $this, 'handle_purge_cache' ) );
		add_action( 'admin_post_speedex_preload_cache', array( $this, 'handle_preload_cache' ) );
		add_action( 'admin_post_speedex_selective_purge', array( $this, 'handle_selective_purge' ) );
		add_action( 'admin_post_speedex_db_clean', array( $this, 'handle_db_clean' ) );
		add_action( 'admin_post_speedex_db_innodb', array( $this, 'handle_db_innodb' ) );
		add_action( 'admin_post_speedex_db_orphans', array( $this, 'handle_db_orphans' ) );
		add_action( 'admin_post_speedex_db_backup', array( $this, 'handle_db_backup' ) );
		add_action( 'admin_post_speedex_apply_preset', array( $this, 'handle_apply_preset' ) );
		add_action( 'admin_post_speedex_import_json', array( $this, 'handle_import_json' ) );
		add_action( 'admin_post_speedex_migrate_plugin', array( $this, 'handle_migrate_plugin' ) );
		add_action( 'admin_post_speedex_export_json', array( $this, 'handle_export_json' ) );
		add_action( 'admin_post_speedex_apply_recommendations', array( $this, 'handle_apply_recommendations' ) );
		add_action( 'admin_post_speedex_bulk_convert_images', array( $this, 'handle_bulk_convert_images' ) );
		add_action( 'admin_post_speedex_bulk_delete_images', array( $this, 'handle_bulk_delete_images' ) );
		add_action( 'admin_post_speedex_reset_settings', array( $this, 'handle_reset_settings' ) );
		add_action( 'admin_post_speedex_apply_recommended_profile', array( $this, 'handle_apply_recommended_profile' ) );
	}

	/**
	 * Return the ordered list of horizontal main navigation tabs.
	 *
	 * @return array<string, string>
	 */
	public function get_tabs() {
		return array(
			'overview' => __( 'Dashboard', 'speedex' ),
			'cache'    => __( 'Cache', 'speedex' ),
			'assets'   => __( 'CSS & JS', 'speedex' ),
			'priority' => __( 'Load Priority', 'speedex' ),
			'media'    => __( 'Media', 'speedex' ),
			'tweaks'   => __( 'WP & Server', 'speedex' ),
			'database' => __( 'Database', 'speedex' ),
			'tools'    => __( 'Tools', 'speedex' ),
		);
	}

	/**
	 * Return key optimizations shown on the Dashboard status grid.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function get_dashboard_features() {
		return array(
			'page_cache'             => array(
				'label' => __( 'Page Cache', 'speedex' ),
				'tab'   => 'cache',
				'field' => 'page_cache',
			),
			'browser_cache'          => array(
				'label' => __( 'Browser Cache', 'speedex' ),
				'tab'   => 'tweaks',
				'field' => 'browser_cache',
			),
			'compression'            => array(
				'label' => __( 'Gzip / Brotli', 'speedex' ),
				'tab'   => 'tweaks',
				'field' => 'compression',
			),
			'cache_preload'          => array(
				'label' => __( 'Cache Preload', 'speedex' ),
				'tab'   => 'cache',
				'field' => 'cache_preload',
			),
			'cache_logged_in'        => array(
				'label' => __( 'Logged-In User Cache', 'speedex' ),
				'tab'   => 'cache',
				'field' => 'cache_logged_in',
			),
			'cache_samples'          => array(
				'label' => __( 'Cache Timing Header', 'speedex' ),
				'tab'   => 'cache',
				'field' => 'cache_samples',
			),
			'minify_html'            => array(
				'label' => __( 'Minify HTML', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'minify_html',
			),
			'minify_css'             => array(
				'label' => __( 'Minify CSS', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'minify_css',
			),
			'combine_css'            => array(
				'label' => __( 'Combine CSS', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'combine_css',
			),
			'rucss'                  => array(
				'label' => __( 'Unused CSS (RUCSS)', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'rucss',
			),
			'minify_js'              => array(
				'label' => __( 'Minify JavaScript', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'minify_js',
			),
			'combine_js'             => array(
				'label' => __( 'Combine JavaScript', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'combine_js',
			),
			'defer_js'               => array(
				'label' => __( 'Defer JavaScript', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'defer_js',
			),
			'delay_js'               => array(
				'label' => __( 'Delay JavaScript', 'speedex' ),
				'tab'   => 'assets',
				'field' => 'delay_js',
			),
			'lazy_load_images'       => array(
				'label'  => __( 'Lazy Load Images', 'speedex' ),
				'tab'    => 'media',
				'subtab' => 'media-lazy',
				'field'  => 'lazy_load_images',
			),
			'lazy_load_iframes'      => array(
				'label'  => __( 'Lazy Load Iframes & Video', 'speedex' ),
				'tab'    => 'media',
				'subtab' => 'media-lazy',
				'field'  => 'lazy_load_iframes',
			),
			'serve_webp_avif'        => array(
				'label'  => __( 'WebP / AVIF', 'speedex' ),
				'tab'    => 'media',
				'subtab' => 'media-cdn',
				'field'  => 'serve_webp_avif',
			),
			'perf_hints'             => array(
				'label' => __( 'LCP Preload Hints', 'speedex' ),
				'tab'   => 'priority',
				'field' => 'perf_hints',
			),
			'product_gallery_lcp'    => array(
				'label' => __( 'Product Gallery Boost', 'speedex' ),
				'tab'   => 'priority',
				'field' => 'product_gallery_lcp',
			),
			'add_missing_dimensions' => array(
				'label' => __( 'CLS Dimensions', 'speedex' ),
				'tab'   => 'priority',
				'field' => 'add_missing_dimensions',
			),
			'disable_google_fonts'   => array(
				'label' => __( 'Disable Google Fonts', 'speedex' ),
				'tab'   => 'priority',
				'field' => 'disable_google_fonts',
			),
			'disable_emojis'         => array(
				'label' => __( 'Disable Emojis', 'speedex' ),
				'tab'   => 'tweaks',
				'field' => 'disable_emojis',
			),
			'woo_disable_scripts'    => array(
				'label' => __( 'Shop Assets on Shop Only', 'speedex' ),
				'tab'   => 'tweaks',
				'field' => 'woo_disable_scripts',
			),
		);
	}

	/**
	 * Calculate an optimization readiness score (0..100) from current settings.
	 *
	 * @param array<string, mixed> $values Current sanitized settings.
	 * @return int
	 */
	public function calculate_score( array $values ) {
		$weights = array(
			'page_cache'             => 25,
			'browser_cache'          => 10,
			'compression'            => 10,
			'minify_css'             => 8,
			'minify_js'              => 8,
			'defer_js'               => 8,
			'delay_js'               => 8,
			'lazy_load_images'       => 8,
			'add_missing_dimensions' => 5,
			'font_display_swap'      => 5,
			'product_gallery_lcp'    => 5,
		);

		$score = 0;
		foreach ( $weights as $key => $points ) {
			if ( ! empty( $values[ $key ] ) ) {
				$score += $points;
			}
		}

		return min( 100, $score );
	}

	/**
	 * Return a concise status label corresponding to a score.
	 *
	 * @param int $score Optimization score (0..100).
	 * @return string
	 */
	public function get_status_label( $score ) {
		$score = (int) $score;
		if ( $score >= 75 ) {
			return __( 'Optimized', 'speedex' );
		}
		if ( $score >= 40 ) {
			return __( 'Partially optimized', 'speedex' );
		}

		return __( 'Needs setup', 'speedex' );
	}

	/**
	 * Return the base64-encoded monochrome SVG speed icon for the WordPress admin sidebar menu.
	 *
	 * @return string
	 */
	private function get_menu_icon_uri() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none">'
			. '<path d="M13.5 2L4 13.5h6.5L9.5 22 20 9.5h-6.5L13.5 2z" fill="#a7aaad"/>'
			. '<path d="M2 7h4M1 11h3" stroke="#a7aaad" stroke-width="1.8" stroke-linecap="round"/>'
			. '</svg>';

		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Standard WordPress SVG data URI menu icon.
	}

	/**
	 * Return the full-bleed bold emerald Speedex brand SVG logo (dynamic lightning speed mark).
	 *
	 * @return string Safe static SVG markup.
	 */
	private function get_brand_logo_svg() {
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 52 52" width="52" height="52" fill="none" aria-hidden="true">'
			. '<path d="M0 40L52 0v14L0 52V40z" fill="#ffffff" fill-opacity="0.08"/>'
			. '<path d="M8 15h10M5 23h9M7 31h7" stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-opacity="0.65"/>'
			. '<path d="M31.5 7L14 28.5h11.5L21 45l17.5-22H27L31.5 7z" fill="#ffffff"/>'
			. '<path d="M39 10l3.5-3M42 18h4M40 27l3 2" stroke="#a7f3d0" stroke-width="2.5" stroke-linecap="round"/>'
			. '</svg>';
	}

	/**
	 * Return a lightweight inline stroke SVG icon by key.
	 *
	 * @param string $name Icon identifier.
	 * @return string Safe static SVG markup.
	 */
	private function get_icon( $name ) {
		$paths = array(
			'overview'   => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
			'cache'      => '<path d="M13 2L4 14h7l-1 8 9-12h-7l1-8z"/>',
			'assets'     => '<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>',
			'media'      => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
			'priority'   => '<path d="M12 2l3 7h7l-5.5 4.5L18.5 21 12 16.5 5.5 21l2-7.5L2 9h7l3-7z"/>',
			'database'   => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
			'tweaks'     => '<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/><circle cx="8" cy="6" r="2" fill="currentColor"/><circle cx="16" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>',
			'tools'      => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
			'lazy'       => '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/>',
			'cdn'        => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18"/>',
			'convert'    => '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
			'clean'      => '<polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/>',
			'innodb'     => '<rect x="2" y="4" width="20" height="6" rx="2"/><rect x="2" y="14" width="20" height="6" rx="2"/><line x1="6" y1="7" x2="6.01" y2="7"/><line x1="6" y1="17" x2="6.01" y2="17"/>',
			'orphans'    => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
			'backup'     => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
			'check'      => '<polyline points="20 6 9 17 4 12"/>',
			'warn'       => '<path d="M12 9v4M12 17h.01M10.3 3.9L1.8 18.2A2 2 0 0 0 3.5 21h17a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
			'folder'     => '<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>',
			'refresh'    => '<polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"/>',
			'save'       => '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
			'external'   => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/>',
			'shield'     => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
		);

		$inner = isset( $paths[ $name ] ) ? $paths[ $name ] : $paths['overview'];

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
	}

	/**
	 * Collect lightweight cache directory metrics (files, total bytes, last modified, preload queue).
	 *
	 * @return array<string, mixed>
	 */
	private function get_cache_stats() {
		$stats = array(
			'files'         => 0,
			'size_bytes'    => 0,
			'last_modified' => 0,
			'queue_count'   => 0,
		);

		if ( defined( 'SPEEDEX_CACHE_DIR' ) ) {
			$pages_dir = SPEEDEX_CACHE_DIR . '/pages';
			if ( is_dir( $pages_dir ) ) {
				try {
					$iterator = new \RecursiveIteratorIterator(
						new \RecursiveDirectoryIterator( $pages_dir, \FilesystemIterator::SKIP_DOTS )
					);
					$cap = 0;
					foreach ( $iterator as $file_info ) {
						if ( ! $file_info->isFile() ) {
							continue;
						}
						++$stats['files'];
						$stats['size_bytes'] += (int) $file_info->getSize();
						$mtime                = (int) $file_info->getMTime();
						if ( $mtime > $stats['last_modified'] ) {
							$stats['last_modified'] = $mtime;
						}
						++$cap;
						if ( $cap >= 10000 ) {
							break;
						}
					}
				} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Ignore unreadable cache subdirs.
					unset( $e );
				}
			}
		}

		if ( function_exists( 'get_option' ) ) {
			$queue = get_option( 'speedex_preload_queue', array() );
			if ( is_array( $queue ) ) {
				$stats['queue_count'] = count( $queue );
			}
		}

		return $stats;
	}

	/**
	 * Register the Speedex dashboard menu with two submenus: Settings and Purge Cache.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Speedex', 'speedex' ),
			__( 'Speedex', 'speedex' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			$this->get_menu_icon_uri(),
			80
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings', 'speedex' ),
			__( 'Settings', 'speedex' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Purge Cache', 'speedex' ),
			__( 'Purge Cache', 'speedex' ),
			'manage_options',
			'speedex-purge-cache',
			array( $this, 'render_purge_redirect' )
		);
	}

	/**
	 * Enqueue admin CSS and JS strictly on the Speedex settings screen.
	 *
	 * @param string $hook_suffix Current admin screen hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		$css_ver = SPEEDEX_VERSION;
		$css_abs = SPEEDEX_DIR . 'assets/css/admin.css';
		if ( is_file( $css_abs ) ) {
			$css_ver .= '.' . (string) filemtime( $css_abs );
		}

		$js_ver = SPEEDEX_VERSION;
		$js_abs = SPEEDEX_DIR . 'assets/js/admin.js';
		if ( is_file( $js_abs ) ) {
			$js_ver .= '.' . (string) filemtime( $js_abs );
		}

		wp_enqueue_style(
			'speedex-admin',
			SPEEDEX_URL . 'assets/css/admin.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'speedex-admin',
			SPEEDEX_URL . 'assets/js/admin.js',
			array(),
			$js_ver,
			true
		);

		wp_localize_script(
			'speedex-admin',
			'speedexAdmin',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( self::SAVE_NONCE_ACTION ),
				'savingText'      => __( 'Saving...', 'speedex' ),
				'savedText'       => __( 'Settings saved.', 'speedex' ),
				'errorText'       => __( 'Could not save settings.', 'speedex' ),
				'runningText'     => __( 'Action started in the background...', 'speedex' ),
				'actionErrorText' => __( 'Action failed. Please check the error log and try again.', 'speedex' ),
				'checkingText'         => __( 'Checking server environment, PHP version, WebP/AVIF support, Object Cache, WooCommerce, and plugin conflicts in the background. Please wait...', 'speedex' ),
				'checkingAdvancedText' => __( 'Running advanced multi-page scan in the background (homepage, post, page, and every public custom post type) — inspecting LCP/CLS images, external origins, inline JS dependencies, UI/slider scripts, fonts, and heavy third-party assets. Depending on site size this may take 1 to several minutes; please wait...', 'speedex' ),
				'copiedText'   => __( 'Copied!', 'speedex' ),
				'activeText'   => __( 'Active', 'speedex' ),
				'offText'      => __( 'Off', 'speedex' ),
			)
		);
	}

	/**
	 * Handle AJAX saving of settings across ALL tabs simultaneously.
	 *
	 * @return void
	 */
	public function handle_ajax_save() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$raw = array();
		if ( isset( $_POST['speedex_settings'] ) && is_array( $_POST['speedex_settings'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized strictly by Settings::sanitize().
			$raw = wp_unslash( $_POST['speedex_settings'] );
		}

		$saved = $this->settings->update( $raw );
		$score = $this->calculate_score( $saved );

		// Sync advanced-cache.php drop-in and WP_CACHE constant safely when page_cache is toggled.
		if ( defined( 'WP_CONTENT_DIR' ) && defined( 'SPEEDEX_CACHE_DIR' ) ) {
			$installer = new \Speedex\PageCache\Installer();
			$dropin    = WP_CONTENT_DIR . '/advanced-cache.php';
			if ( ! empty( $saved['page_cache'] ) ) {
				$ttl       = max( 60, (int) $saved['cache_lifespan'] * 3600 );
				$pg_params = isset( $saved['cache_pagination_params'] ) && is_array( $saved['cache_pagination_params'] ) ? $saved['cache_pagination_params'] : null;
				$installer->install( $dropin, SPEEDEX_CACHE_DIR, $ttl, false, $pg_params );
				$installer->enable_wp_cache();
			} else {
				$installer->uninstall( $dropin );
				$installer->disable_wp_cache();
			}
		}

		// Sync Apache .htaccess rules safely when running in apache/auto mode.
		if ( defined( 'ABSPATH' ) ) {
			$server_mode = isset( $saved['server_mode'] ) ? (string) $saved['server_mode'] : 'auto';
			if ( in_array( $server_mode, array( 'auto', 'apache' ), true ) ) {
				( new \Speedex\Server\HtaccessManager() )->apply(
					ABSPATH . '.htaccess',
					array(
						'compression'   => ! empty( $saved['compression'] ),
						'browser_cache' => ! empty( $saved['browser_cache'] ),
						'page_cache'    => ! empty( $saved['page_cache'] ),
					)
				);
			}
		}

		// Auto-queue preload when Cache Preload is enabled.
		if ( ! empty( $saved['page_cache'] ) && ! empty( $saved['cache_preload'] ) ) {
			$preload = new \Speedex\PageCache\Preload();
			if ( 0 === $preload->queue_count() ) {
				$preload->queue_all();
			}
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( 'speedex_preload_cron' ) ) {
				wp_schedule_single_event( time() + 10, 'speedex_preload_cron' );
			}
		}

		wp_send_json_success(
			array(
				'message'     => __( 'Settings saved.', 'speedex' ),
				'score'       => $score,
				'statusLabel' => $this->get_status_label( $score ),
				'cacheStats'  => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Format cache directory, media, and database metrics for live AJAX UI updates.
	 *
	 * @return array<string, string>
	 */
	private function format_cache_stats_payload() {
		$cache     = $this->get_cache_stats();
		$heavy_key = 'speedex_overview_heavy_stats';
		$heavy     = function_exists( 'get_transient' ) ? get_transient( $heavy_key ) : false;

		if ( ! is_array( $heavy ) ) {
			$media_counts = $this->get_media_counts();
			$myisam_count = 0;
			$orphan_count = 0;
			global $wpdb;
			if ( isset( $wpdb ) && is_object( $wpdb ) ) {
				$db_opt         = new DatabaseOptimizer( $wpdb, $this->settings );
				$myisam_count   = count( $db_opt->get_myisam_tables() );
				$orphan_scanner = new \Speedex\Tools\OrphanTablesScanner( $wpdb );
				$orphan_groups  = $orphan_scanner->scan();
				$orphan_count   = count( $orphan_groups['known_deleted'] );
			}
			$heavy = array(
				'needs_convert' => (int) $media_counts['needs_convert'],
				'modern_format' => (int) $media_counts['modern_format'],
				'myisam_count'  => (int) $myisam_count,
				'orphan_count'  => (int) $orphan_count,
			);
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $heavy_key, $heavy, 60 );
			}
		}

		$last_modified = $cache['last_modified'] > 0
			? sprintf(
				/* translators: %s: human-readable time difference. */
				__( '%s ago', 'speedex' ),
				human_time_diff( (int) $cache['last_modified'], time() )
			)
			: '—';

		return array(
			'files'         => number_format_i18n( (int) $cache['files'] ),
			'size'          => (string) size_format( (int) $cache['size_bytes'], 1 ),
			'last_modified' => $last_modified,
			'last_preload'  => $this->format_last_preload_label(),
			'queue_count'   => number_format_i18n( (int) $cache['queue_count'] ),
			'needs_convert' => number_format_i18n( (int) $heavy['needs_convert'] ),
			'modern_format' => number_format_i18n( (int) $heavy['modern_format'] ),
			'myisam_count'  => number_format_i18n( (int) $heavy['myisam_count'] ),
			'orphan_count'  => number_format_i18n( (int) $heavy['orphan_count'] ),
		);
	}

	/**
	 * Format the last Preload cycle timestamp in the site's local timezone.
	 *
	 * @return string
	 */
	private function format_last_preload_label() {
		$ts = ( new \Speedex\PageCache\Preload() )->get_last_run();
		if ( $ts <= 0 ) {
			return __( 'Last Preload: Not run yet', 'speedex' );
		}

		$time_str = function_exists( 'wp_date' ) ? wp_date( 'H:i', $ts ) : gmdate( 'H:i', $ts );
		$run_day  = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', $ts ) : gmdate( 'Y-m-d', $ts );
		$today    = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$yday     = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', time() - 86400 ) : gmdate( 'Y-m-d', time() - 86400 );

		if ( $run_day === $today ) {
			/* translators: %s: local time in HH:MM format. */
			return sprintf( __( 'Last Preload: Today at %s', 'speedex' ), $time_str );
		}
		if ( $run_day === $yday ) {
			/* translators: %s: local time in HH:MM format. */
			return sprintf( __( 'Last Preload: Yesterday at %s', 'speedex' ), $time_str );
		}

		/* translators: 1: date in YYYY-MM-DD format, 2: local time in HH:MM format. */
		return sprintf( __( 'Last Preload: %1$s at %2$s', 'speedex' ), $run_day, $time_str );
	}

	/**
	 * Handle instant AJAX cache purge without reloading the settings screen.
	 *
	 * @return void
	 */
	public function handle_ajax_purge_cache() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		Plugin::instance()->page_cache()->purge_all();

		wp_send_json_success(
			array(
				'message'    => __( 'Speedex page cache purged.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX manual cache preload without reloading the settings screen.
	 *
	 * @return void
	 */
	public function handle_ajax_preload_cache() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		Plugin::instance()->page_cache()->start_manual_preload( 5 );

		wp_send_json_success(
			array(
				'message'    => __( 'Cache preload scheduled in the background.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Return lightweight live cache directory metrics for 10-second Dashboard polling.
	 *
	 * @return void
	 */
	public function handle_ajax_cache_stats() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		wp_send_json_success(
			array(
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX batch conversion of JPG/JPEG/PNG images to WebP/AVIF.
	 *
	 * @return void
	 */
	public function handle_ajax_bulk_convert_images() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$converter = Plugin::instance()->image_converter();
		$format    = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : (string) $this->settings->get( 'image_convert_format', 'webp' );
		if ( ! in_array( $format, array( 'webp', 'avif' ), true ) ) {
			$format = 'webp';
		}
		$quality     = isset( $_POST['quality'] ) ? max( 60, min( 100, absint( wp_unslash( $_POST['quality'] ) ) ) ) : (int) $this->settings->get( 'image_convert_quality', 88 );
		$skip_larger = isset( $_POST['skip_larger'] ) ? ( '1' === sanitize_text_field( wp_unslash( $_POST['skip_larger'] ) ) ) : (bool) $this->settings->get( 'image_convert_skip_larger', true );

		$result = $converter->bulk_convert_batch( 20, 0, $format, $quality, $skip_larger );
		if ( ! empty( $result['unsupported_format'] ) ) {
			wp_send_json_error(
				array(
					'message'    => sprintf(
						/* translators: %s: image format name (WEBP or AVIF). */
						__( 'This server does not support %s encoding via GD or Imagick.', 'speedex' ),
						strtoupper( $format )
					),
					'cacheStats' => $this->format_cache_stats_payload(),
				)
			);
		}

		$count     = isset( $result['converted_files'] ) ? (int) $result['converted_files'] : 0;
		$processed = isset( $result['processed'] ) ? (int) $result['processed'] : 0;
		$skipped   = isset( $result['skipped_larger'] ) ? (int) $result['skipped_larger'] : 0;
		$failed    = isset( $result['failed'] ) ? (int) $result['failed'] : 0;

		if ( 0 === $processed ) {
			$message = __( 'All eligible JPG/PNG images are already converted or no JPG/PNG images were found.', 'speedex' );
		} elseif ( 0 === $count && $skipped > 0 && 0 === $failed ) {
			$message = sprintf(
				/* translators: %d: number of skipped image files. */
				__( 'No smaller files created (%d skipped as larger than original).', 'speedex' ),
				$skipped
			);
		} else {
			$message = sprintf(
				/* translators: 1: converted count, 2: target format, 3: skipped count, 4: failed count. */
				__( 'Converted %1$d file(s) to %2$s (skipped larger: %3$d, failed: %4$d).', 'speedex' ),
				$count,
				strtoupper( $format ),
				$skipped,
				$failed
			);
		}

		wp_send_json_success(
			array(
				'message'    => $message,
				'cacheStats' => $this->format_cache_stats_payload(),
				'summary'    => $result,
			)
		);
	}

	/**
	 * Handle instant AJAX database cleanup tasks without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_db_clean() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		global $wpdb;
		$optimizer = new DatabaseOptimizer( $wpdb, $this->settings );
		$task      = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : 'all';
		$keep      = (int) $this->settings->get( 'db_keep_revisions', 0 );

		if ( 'revisions' === $task ) {
			$optimizer->clean_revisions( $keep );
		} elseif ( 'auto_drafts' === $task ) {
			$optimizer->clean_auto_drafts();
		} elseif ( 'trashed_posts' === $task ) {
			$optimizer->clean_trashed_posts();
		} elseif ( 'orphan_postmeta' === $task ) {
			$optimizer->clean_orphan_postmeta();
		} elseif ( 'spam_comments' === $task ) {
			$optimizer->clean_spam_comments();
		} elseif ( 'trashed_comments' === $task ) {
			$optimizer->clean_trashed_comments();
		} elseif ( 'trackbacks' === $task ) {
			$optimizer->clean_trackbacks();
		} elseif ( 'expired_transients' === $task ) {
			$optimizer->clean_expired_transients();
		} elseif ( 'all_transients' === $task ) {
			$optimizer->clean_all_transients();
		} elseif ( 'optimize' === $task ) {
			$optimizer->optimize_tables();
		} else {
			$optimizer->clean_revisions( $keep );
			$optimizer->clean_auto_drafts();
			$optimizer->clean_trashed_posts();
			$optimizer->clean_orphan_postmeta();
			$optimizer->clean_spam_comments();
			$optimizer->clean_trashed_comments();
			$optimizer->clean_trackbacks();
			$optimizer->clean_expired_transients();
			$optimizer->clean_all_transients();
			$optimizer->optimize_tables();
		}

		$db_counts = $optimizer->get_summary( $keep );

		wp_send_json_success(
			array(
				'message'    => __( 'Database cleanup task completed.', 'speedex' ),
				'dbCounts'   => $db_counts,
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX conversion of MyISAM tables to InnoDB without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_db_innodb() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$confirmed = isset( $_POST['backup_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['backup_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_send_json_error(
				array( 'message' => __( 'Please confirm that you have taken a SQL backup before converting tables to InnoDB.', 'speedex' ) )
			);
		}

		global $wpdb;
		$optimizer = new DatabaseOptimizer( $wpdb, $this->settings );
		$target    = isset( $_POST['table_name'] ) ? sanitize_text_field( wp_unslash( $_POST['table_name'] ) ) : '__all__';

		if ( '__all__' === $target ) {
			$tables = array_column( $optimizer->get_myisam_tables(), 'name' );
		} else {
			$tables = array( $target );
		}

		$result    = $optimizer->convert_tables_to_innodb( $tables, true );
		$remaining = $optimizer->get_myisam_tables();
		$converted = isset( $result['converted'] ) && is_array( $result['converted'] ) ? $result['converted'] : array();

		wp_send_json_success(
			array(
				'message'    => sprintf(
					/* translators: %d: number of converted database tables. */
					__( 'Converted %d table(s) to InnoDB.', 'speedex' ),
					count( $converted )
				),
				'removed'    => $converted,
				'remaining'  => count( $remaining ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX deletion of confirmed orphan tables without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_db_orphans() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$confirmed = isset( $_POST['backup_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['backup_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_send_json_error(
				array( 'message' => __( 'Please confirm that you have taken a SQL backup before deleting orphan tables.', 'speedex' ) )
			);
		}

		global $wpdb;
		$scanner = new \Speedex\Tools\OrphanTablesScanner( $wpdb );
		$target  = isset( $_POST['orphan_table'] ) ? sanitize_text_field( wp_unslash( $_POST['orphan_table'] ) ) : '__selected__';
		$tables  = array();

		if ( '__selected__' === $target && isset( $_POST['orphan_tables'] ) && is_array( $_POST['orphan_tables'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly against OrphanTablesScanner allow-list.
			$tables = array_map( 'sanitize_text_field', wp_unslash( $_POST['orphan_tables'] ) );
		} elseif ( '__selected__' !== $target && '' !== $target ) {
			$tables = array( $target );
		}

		if ( empty( $tables ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Please select at least one orphan table to delete.', 'speedex' ) )
			);
		}

		$result  = $scanner->drop_tables( $tables, true );
		$dropped = isset( $result['dropped'] ) && is_array( $result['dropped'] ) ? $result['dropped'] : array();
		$groups  = $scanner->scan();
		$left    = isset( $groups['known_deleted'] ) ? count( $groups['known_deleted'] ) : 0;

		wp_send_json_success(
			array(
				'message'    => sprintf(
					/* translators: %d: number of deleted orphan tables. */
					__( 'Deleted %d orphan table(s).', 'speedex' ),
					count( $dropped )
				),
				'removed'    => $dropped,
				'remaining'  => $left,
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX selective cache purge without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_selective_purge() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : 'all';
		$cache = Plugin::instance()->page_cache();

		$purged_items = 0;

		if ( 'home' === $scope && function_exists( 'home_url' ) ) {
			$cache->purge_url( home_url( '/' ) );
		} elseif ( 'opcode' === $scope && function_exists( 'opcache_reset' ) ) {
			opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Triggered explicitly by admin.
		} elseif ( 'list' === $scope ) {
			$raw_items = isset( $_POST['purge_items'] ) ? (string) sanitize_textarea_field( wp_unslash( $_POST['purge_items'] ) ) : '';
			$type      = isset( $_POST['purge_by_type'] ) ? sanitize_key( wp_unslash( $_POST['purge_by_type'] ) ) : 'url';
			$lines     = preg_split( '/\r\n|\r|\n/', $raw_items );
			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$item = trim( $line );
					if ( '' === $item ) {
						continue;
					}
					if ( 'url' === $type ) {
						$cache->purge_url( esc_url_raw( $item ) );
						++$purged_items;
					} elseif ( 'id' === $type && function_exists( 'get_permalink' ) ) {
						$link = get_permalink( absint( $item ) );
						if ( $link ) {
							$cache->purge_url( $link );
							++$purged_items;
						}
					} elseif ( 'category' === $type && function_exists( 'get_category_link' ) && function_exists( 'get_category_by_slug' ) ) {
						$cat = get_category_by_slug( sanitize_title( $item ) );
						if ( $cat && ! is_wp_error( $cat ) ) {
							$cache->purge_url( get_category_link( $cat->term_id ) );
							++$purged_items;
						}
					} elseif ( 'tag' === $type && function_exists( 'get_term_by' ) && function_exists( 'get_tag_link' ) ) {
						$tag = get_term_by( 'slug', sanitize_title( $item ), 'post_tag' );
						if ( $tag && ! is_wp_error( $tag ) ) {
							$cache->purge_url( get_tag_link( $tag->term_id ) );
							++$purged_items;
						}
					}
				}
			}
			if ( 0 === $purged_items ) {
				wp_send_json_error(
					array(
						'message'    => __( 'Please enter at least one valid URL, tag, post ID, or category.', 'speedex' ),
						'cacheStats' => $this->format_cache_stats_payload(),
					)
				);
			}
		} else {
			$cache->purge_all();
		}

		$msg = 'list' === $scope
			? sprintf(
				/* translators: %d: number of purged cache targets. */
				__( 'Purged %d item(s) successfully.', 'speedex' ),
				$purged_items
			)
			: __( 'Cache purged successfully.', 'speedex' );

		wp_send_json_success(
			array(
				'message'    => $msg,
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX JSON settings import without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_import_json() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly as JSON and sanitized via Settings::sanitize().
		$raw    = isset( $_POST['import_json'] ) ? wp_unslash( $_POST['import_json'] ) : '';
		$result = ( new PresetsAndTransfer() )->import_json( $raw, $this->settings );

		if ( null === $result ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid JSON payload. Nothing was changed.', 'speedex' ) )
			);
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Settings imported successfully.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX migration from another caching/optimization plugin without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_migrate_plugin() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$source = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$result = ( new PresetsAndTransfer() )->import_from_plugin( $source, $this->settings );

		if ( null === $result ) {
			wp_send_json_error(
				array( 'message' => __( 'No compatible settings were found for the selected plugin.', 'speedex' ) )
			);
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Compatible settings migrated successfully.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX preset or recommended profile application without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_apply_preset() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';

		if ( 'recommended' === $preset ) {
			$report = ( new SiteAnalyzer() )->analyze( $this->settings, true );
			if ( ! empty( $report['recommendations'] ) && is_array( $report['recommendations'] ) ) {
				$this->settings->update( $report['recommendations'] );
			}
		} else {
			( new PresetsAndTransfer() )->apply_preset( $preset, $this->settings );
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Optimization profile applied successfully.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX factory reset of Speedex settings without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_reset_settings() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$confirmed = isset( $_POST['reset_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['reset_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_send_json_error(
				array( 'message' => __( 'Please confirm the reset checkbox first.', 'speedex' ) )
			);
		}

		$this->settings->update( Settings::defaults() );
		if ( function_exists( 'delete_option' ) ) {
			delete_option( SiteAnalyzer::RECOMMENDATION_OPTION );
			delete_option( 'speedex_preload_queue' );
		}
		Plugin::instance()->page_cache()->purge_all();

		wp_send_json_success(
			array(
				'message'    => __( 'All Speedex settings have been reset to defaults and the cache was purged.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX application of SiteAnalyzer recommendations without page reload.
	 *
	 * @return void
	 */
	public function handle_ajax_apply_recommendations() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$recs = get_option( SiteAnalyzer::RECOMMENDATION_OPTION, array() );
		if ( is_array( $recs ) && ! empty( $recs ) ) {
			$this->settings->update( $recs );
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Recommended settings applied successfully.', 'speedex' ),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle instant AJAX deletion of ONLY Speedex-converted WebP/AVIF files.
	 *
	 * @return void
	 */
	public function handle_ajax_bulk_delete_images() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$result = Plugin::instance()->image_converter()->bulk_delete_converted_batch( 50 );
		$count  = isset( $result['deleted_files'] ) ? (int) $result['deleted_files'] : 0;

		wp_send_json_success(
			array(
				'message'    => sprintf(
					/* translators: %d: number of deleted converted files. */
					__( 'Deleted %d Speedex-converted file(s). Original uploads were not touched.', 'speedex' ),
					$count
				),
				'cacheStats' => $this->format_cache_stats_payload(),
			)
		);
	}

	/**
	 * Handle AJAX site environment check for the Dashboard card.
	 *
	 * @return void
	 */
	public function handle_ajax_site_check() {
		check_ajax_referer( self::SAVE_NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'You do not have permission to perform this action.', 'speedex' ) ),
				403
			);
		}

		$advanced = isset( $_POST['advanced'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['advanced'] ) );
		$report   = ( new SiteAnalyzer() )->analyze( $this->settings, $advanced );

		wp_send_json_success(
			array(
				'summary'          => implode( "\n", $report['findings'] ),
				'findings'         => $report['findings'],
				'activeItems'      => isset( $report['active_items'] ) ? $report['active_items'] : array(),
				'recommendedItems' => isset( $report['recommended_items'] ) ? $report['recommended_items'] : array(),
				'stats'            => isset( $report['stats'] ) ? $report['stats'] : array(),
				'advanced'         => $report['advanced'],
				'labels'           => array(
					'checked'         => __( 'Items Checked', 'speedex' ),
					'active'          => __( 'Already Active', 'speedex' ),
					'missing'         => __( 'Needs Enabling', 'speedex' ),
					'activeHeading'   => __( 'Active Features & Optimal Settings', 'speedex' ),
					'missingHeading'  => __( 'Recommended to Enable / Update', 'speedex' ),
					'findingsHeading' => __( 'Environment & Live Scan Details', 'speedex' ),
					'allGood'         => __( 'All checked optimizations are already active and matched to this site.', 'speedex' ),
				),
				'applyUrl'         => add_query_arg(
					array(
						'action'   => 'speedex_apply_recommendations',
						'_wpnonce' => wp_create_nonce( self::IMPORT_NONCE_ACTION ),
					),
					admin_url( 'admin-post.php' )
				),
				'applyLabel'       => __( 'Apply Recommendations', 'speedex' ),
			)
		);
	}

	/**
	 * Apply the last computed SiteAnalyzer recommendations (including auto-filled exclusions).
	 *
	 * @return void
	 */
	public function handle_apply_recommendations() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$recs = get_option( SiteAnalyzer::RECOMMENDATION_OPTION, array() );
		if ( is_array( $recs ) && ! empty( $recs ) ) {
			$this->settings->update( $recs );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_preset=recommended' ) );
		exit;
	}

	/**
	 * Convert a batch of existing JPG/JPEG/PNG library attachments to WebP/AVIF.
	 *
	 * @return void
	 */
	public function handle_bulk_convert_images() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$summary = Plugin::instance()->image_converter()->bulk_convert_batch( 20 );
		$url     = add_query_arg(
			array(
				'page'               => self::MENU_SLUG,
				'speedex_img_action' => 'convert',
				'speedex_img_count'  => isset( $summary['converted_files'] ) ? (int) $summary['converted_files'] : 0,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url . '#tab=media' );
		exit;
	}

	/**
	 * Reset all Speedex settings back to factory defaults and purge cached files.
	 *
	 * @return void
	 */
	public function handle_reset_settings() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$confirmed = isset( $_POST['reset_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['reset_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '#tab=tools' ) );
			exit;
		}

		$this->settings->update( Settings::defaults() );
		if ( function_exists( 'delete_option' ) ) {
			delete_option( SiteAnalyzer::RECOMMENDATION_OPTION );
			delete_option( 'speedex_preload_queue' );
		}
		Plugin::instance()->page_cache()->purge_all();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_reset=1' ) );
		exit;
	}

	/**
	 * Delete a batch of ONLY Speedex-converted image files (never touches user uploads).
	 *
	 * @return void
	 */
	public function handle_bulk_delete_images() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$summary = Plugin::instance()->image_converter()->bulk_delete_converted_batch( 20 );
		$url     = add_query_arg(
			array(
				'page'               => self::MENU_SLUG,
				'speedex_img_action' => 'delete',
				'speedex_img_count'  => isset( $summary['deleted_files'] ) ? (int) $summary['deleted_files'] : 0,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $url . '#tab=media' );
		exit;
	}

	/**
	 * Handle cache purge action from admin bar, header, dashboard, or submenu.
	 *
	 * @return void
	 */
	public function handle_purge_cache() {
		check_admin_referer( self::PURGE_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		Plugin::instance()->page_cache()->purge_all();

		$referer  = function_exists( 'wp_get_referer' ) ? wp_get_referer() : false;
		$redirect = $referer
			? add_query_arg( 'speedex_purged', '1', $referer )
			: add_query_arg(
				array(
					'page'           => self::MENU_SLUG,
					'speedex_purged' => '1',
				),
				admin_url( 'admin.php' )
			);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handle manual cache preload trigger from the Dashboard card.
	 *
	 * @return void
	 */
	public function handle_preload_cache() {
		check_admin_referer( self::PRELOAD_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$summary = Plugin::instance()->page_cache()->start_manual_preload( 5 );

		$redirect = add_query_arg(
			array(
				'page'              => self::MENU_SLUG,
				'speedex_preloaded' => '1',
				'speedex_warmed'    => isset( $summary['succeeded'] ) ? (int) $summary['succeeded'] : 0,
				'speedex_queued'    => isset( $summary['remaining'] ) ? (int) $summary['remaining'] : 0,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Stream a phpMyAdmin-compatible .sql database backup directly to the administrator.
	 *
	 * @return void
	 */
	public function handle_db_backup() {
		check_admin_referer( self::BACKUP_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$backup   = new DatabaseBackup();
		$sql      = $backup->export_sql();
		$filename = 'speedex-db-backup-' . gmdate( 'Y-m-d-His' ) . '.sql';

		nocache_headers();
		header( 'Content-Type: application/sql; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw SQL file download.
		echo $sql;
		exit;
	}

	/**
	 * Apply a one-click optimization preset via authorized admin_post request.
	 *
	 * @return void
	 */
	public function handle_apply_preset() {
		check_admin_referer( self::PRESET_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$preset = isset( $_GET['preset'] ) ? sanitize_key( wp_unslash( $_GET['preset'] ) ) : '';
		( new PresetsAndTransfer() )->apply_preset( $preset, $this->settings );

		$redirect = add_query_arg(
			array(
				'page'           => self::MENU_SLUG,
				'speedex_preset' => $preset,
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Handle selective cache purge actions (homepage, pages, 403/404/500, CSS/JS, opcode, or list).
	 *
	 * @return void
	 */
	public function handle_selective_purge() {
		check_admin_referer( self::SELECTIVE_PURGE_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$scope = isset( $_REQUEST['scope'] ) ? sanitize_key( wp_unslash( $_REQUEST['scope'] ) ) : 'all';
		$cache = Plugin::instance()->page_cache();

		if ( 'home' === $scope && function_exists( 'home_url' ) ) {
			$cache->purge_url( home_url( '/' ) );
		} elseif ( 'opcode' === $scope && function_exists( 'opcache_reset' ) ) {
			opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Triggered explicitly by admin.
		} elseif ( 'list' === $scope && isset( $_POST['purge_items'] ) ) {
			$type  = isset( $_POST['purge_by_type'] ) ? sanitize_key( wp_unslash( $_POST['purge_by_type'] ) ) : 'url';
			$lines = preg_split( '/\r\n|\r|\n/', (string) sanitize_textarea_field( wp_unslash( $_POST['purge_items'] ) ) );
			if ( is_array( $lines ) ) {
				foreach ( $lines as $line ) {
					$item = trim( $line );
					if ( '' === $item ) {
						continue;
					}
					if ( 'url' === $type ) {
						$cache->purge_url( esc_url_raw( $item ) );
					} elseif ( 'id' === $type && function_exists( 'get_permalink' ) ) {
						$link = get_permalink( absint( $item ) );
						if ( $link ) {
							$cache->purge_url( $link );
						}
					} elseif ( 'category' === $type && function_exists( 'get_category_link' ) && function_exists( 'get_category_by_slug' ) ) {
						$cat = get_category_by_slug( sanitize_title( $item ) );
						if ( $cat && ! is_wp_error( $cat ) ) {
							$cache->purge_url( get_category_link( $cat->term_id ) );
						}
					} elseif ( 'tag' === $type && function_exists( 'get_term_by' ) && function_exists( 'get_tag_link' ) ) {
						$tag = get_term_by( 'slug', sanitize_title( $item ), 'post_tag' );
						if ( $tag && ! is_wp_error( $tag ) ) {
							$cache->purge_url( get_tag_link( $tag->term_id ) );
						}
					}
				}
			}
		} else {
			$cache->purge_all();
		}

		$redirect = add_query_arg(
			array(
				'page'           => self::MENU_SLUG,
				'speedex_purged' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Execute a single database cleanup task or full cleanup.
	 *
	 * @return void
	 */
	public function handle_db_clean() {
		check_admin_referer( self::DB_CLEAN_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		global $wpdb;
		$optimizer = new DatabaseOptimizer( $wpdb, $this->settings );
		$task      = isset( $_GET['task'] ) ? sanitize_key( wp_unslash( $_GET['task'] ) ) : 'all';
		$keep      = (int) $this->settings->get( 'db_keep_revisions', 0 );

		if ( 'revisions' === $task ) {
			$optimizer->clean_revisions( $keep );
		} elseif ( 'auto_drafts' === $task ) {
			$optimizer->clean_auto_drafts();
		} elseif ( 'trashed_posts' === $task ) {
			$optimizer->clean_trashed_posts();
		} elseif ( 'spam_comments' === $task ) {
			$optimizer->clean_spam_comments();
		} elseif ( 'trashed_comments' === $task ) {
			$optimizer->clean_trashed_comments();
		} elseif ( 'expired_transients' === $task ) {
			$optimizer->clean_expired_transients();
		} elseif ( 'optimize' === $task ) {
			$optimizer->optimize_tables();
		} else {
			$optimizer->clean_revisions( $keep );
			$optimizer->clean_auto_drafts();
			$optimizer->clean_trashed_posts();
			$optimizer->clean_spam_comments();
			$optimizer->clean_trashed_comments();
			$optimizer->clean_expired_transients();
			$optimizer->optimize_tables();
		}

		$redirect = add_query_arg(
			array(
				'page'             => self::MENU_SLUG,
				'speedex_db_clean' => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Convert a single MyISAM table or all MyISAM tables to InnoDB after backup confirmation.
	 *
	 * @return void
	 */
	public function handle_db_innodb() {
		check_admin_referer( self::DB_INNODB_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$confirmed = isset( $_POST['backup_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['backup_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_innodb=confirm#tab=database&subtab=db-innodb' ) );
			exit;
		}

		global $wpdb;
		$optimizer = new DatabaseOptimizer( $wpdb, $this->settings );
		$target    = isset( $_POST['table_name'] ) ? sanitize_text_field( wp_unslash( $_POST['table_name'] ) ) : '__all__';

		if ( '__all__' === $target ) {
			$tables = array_column( $optimizer->get_myisam_tables(), 'name' );
		} else {
			$tables = array( $target );
		}

		$optimizer->convert_tables_to_innodb( $tables, true );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_innodb=1#tab=database&subtab=db-innodb' ) );
		exit;
	}

	/**
	 * Safely drop selected orphan tables (or a single table) only after explicit backup confirmation.
	 *
	 * @return void
	 */
	public function handle_db_orphans() {
		check_admin_referer( self::DB_INNODB_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$confirmed = isset( $_POST['backup_confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['backup_confirmed'] ) );
		if ( ! $confirmed ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_orphans=confirm#tab=database&subtab=db-orphans' ) );
			exit;
		}

		global $wpdb;
		$scanner = new \Speedex\Tools\OrphanTablesScanner( $wpdb );
		$target  = isset( $_POST['orphan_table'] ) ? sanitize_text_field( wp_unslash( $_POST['orphan_table'] ) ) : '__selected__';
		$tables  = array();

		if ( '__selected__' === $target && isset( $_POST['orphan_tables'] ) && is_array( $_POST['orphan_tables'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly against OrphanTablesScanner allow-list.
			$tables = array_map( 'sanitize_text_field', wp_unslash( $_POST['orphan_tables'] ) );
		} elseif ( '__selected__' !== $target && '' !== $target ) {
			$tables = array( $target );
		}

		if ( ! empty( $tables ) ) {
			$scanner->drop_tables( $tables, true );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_orphans=1#tab=database&subtab=db-orphans' ) );
		exit;
	}

	/**
	 * Download Speedex settings as a JSON file.
	 *
	 * @return void
	 */
	public function handle_export_json() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$json     = ( new PresetsAndTransfer() )->export_json( $this->settings );
		$filename = 'speedex-settings-' . gmdate( 'Y-m-d' ) . '.json';

		nocache_headers();
		header( 'Content-Type: application/json; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download.
		echo $json;
		exit;
	}

	/**
	 * Import Speedex settings from pasted JSON payload.
	 *
	 * @return void
	 */
	public function handle_import_json() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated strictly as JSON and sanitized via Settings::sanitize().
		$raw    = isset( $_POST['import_json'] ) ? wp_unslash( $_POST['import_json'] ) : '';
		$result = ( new PresetsAndTransfer() )->import_json( $raw, $this->settings );
		$flag   = null !== $result ? '1' : '0';

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_imported=' . $flag . '#tab=tools' ) );
		exit;
	}

	/**
	 * Migrate settings from another caching/optimization plugin.
	 *
	 * @return void
	 */
	public function handle_migrate_plugin() {
		check_admin_referer( self::IMPORT_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$source = isset( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$result = ( new PresetsAndTransfer() )->import_from_plugin( $source, $this->settings );
		$flag   = null !== $result ? '1' : '0';

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_migrated=' . $flag . '#tab=tools' ) );
		exit;
	}

	/**
	 * Run advanced SiteAnalyzer and apply the tailored profile for this site and web server.
	 *
	 * @return void
	 */
	public function handle_apply_recommended_profile() {
		check_admin_referer( self::PRESET_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$report = ( new SiteAnalyzer() )->analyze( $this->settings, true );
		if ( ! empty( $report['recommendations'] ) && is_array( $report['recommendations'] ) ) {
			$this->settings->update( $report['recommendations'] );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&speedex_preset=recommended' ) );
		exit;
	}

	/**
	 * Collect lightweight live counts of media images needing WebP/AVIF conversion.
	 *
	 * @return array<string, int>
	 */
	private function get_media_counts() {
		$counts = array(
			'needs_convert' => 0,
			'modern_format' => 0,
		);

		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return $counts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight single-pass attachment mime summary for admin dashboard.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_mime_type, COUNT(ID) AS cnt FROM {$wpdb->posts} WHERE post_type = %s AND post_mime_type IN (%s, %s, %s, %s) GROUP BY post_mime_type",
				'attachment',
				'image/jpeg',
				'image/png',
				'image/webp',
				'image/avif'
			),
			ARRAY_A
		);

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$mime = isset( $row['post_mime_type'] ) ? (string) $row['post_mime_type'] : '';
				$cnt  = isset( $row['cnt'] ) ? (int) $row['cnt'] : 0;
				if ( in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
					$counts['needs_convert'] += $cnt;
				} elseif ( in_array( $mime, array( 'image/webp', 'image/avif' ), true ) ) {
					$counts['modern_format'] += $cnt;
				}
			}
		}

		// Count JPEG/PNG attachments already converted by Speedex so live stats reflect conversions immediately.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight single-pass meta count for admin dashboard.
		$converted_cnt = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				\Speedex\Media\ImageConverter::META_KEY
			)
		);
		if ( $converted_cnt > 0 ) {
			$applied                  = min( $counts['needs_convert'], $converted_cnt );
			$counts['needs_convert'] -= $applied;
			$counts['modern_format'] += $applied;
		}

		return $counts;
	}

	/**
	 * Render a confirmation trigger page for the Purge Cache dashboard submenu.
	 *
	 * @return void
	 */
	public function render_purge_redirect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$purge_url = wp_nonce_url(
			admin_url( 'admin-post.php?action=speedex_purge_cache' ),
			self::PURGE_NONCE_ACTION
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Purge Cache', 'speedex' ); ?></h1>
			<p><?php esc_html_e( 'Click the button below to clear all cached pages.', 'speedex' ); ?></p>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( $purge_url ); ?>">
					<?php esc_html_e( 'Purge All Cache', 'speedex' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render the full Speedex admin settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		$values    = $this->settings->all();
		$score     = $this->calculate_score( $values );
		$status    = $this->get_status_label( $score );
		$tabs      = $this->get_tabs();
		$features  = $this->get_dashboard_features();
		$env       = Plugin::instance()->server()->get_environment_info();
		$oc        = ( new ObjectCacheStatus( Plugin::instance()->server() ) )->get_report();
		$cache     = $this->get_cache_stats();
		$conflicts = ( new ConflictNotice() )->detect_conflicts();
		global $wpdb;
		$db_opt         = new DatabaseOptimizer( $wpdb, $this->settings );
		$myisam_count   = count( $db_opt->get_myisam_tables() );
		$orphan_scanner = new \Speedex\Tools\OrphanTablesScanner( $wpdb );
		$orphan_groups  = $orphan_scanner->scan();
		$orphan_count   = count( $orphan_groups['known_deleted'] );
		$media_counts   = $this->get_media_counts();

		$active_count = 0;
		foreach ( $features as $f_key => $f_meta ) {
			$is_feature_on = ( 'serve_webp_avif' === $f_key )
				? ( ! empty( $values['serve_webp_avif'] ) || ! empty( $values['image_convert_auto'] ) )
				: ! empty( $values[ $f_key ] );
			if ( $is_feature_on ) {
				++$active_count;
			}
		}
		$total_count = count( $features );
		$active_pct  = $total_count > 0 ? (int) round( ( $active_count / $total_count ) * 100 ) : 0;

		$circumference = 2 * M_PI * 54;
		$dash_offset   = $circumference * ( 1 - ( max( 0, min( 100, $active_pct ) ) / 100 ) );
		$state_mod     = '';
		if ( $active_pct < 40 ) {
			$state_mod = ' is-low';
		} elseif ( $active_pct < 75 ) {
			$state_mod = ' is-medium';
		}

		$purge_url     = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_purge_cache' ), self::PURGE_NONCE_ACTION );
		$preload_url   = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_preload_cache' ), self::PRELOAD_NONCE_ACTION );
		$backup_url    = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_db_backup' ), self::BACKUP_NONCE_ACTION );
		$psi_url       = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( home_url( '/' ) );
		$size_display  = size_format( (int) $cache['size_bytes'], 1 );
		$last_modified = $cache['last_modified'] > 0
			? sprintf(
				/* translators: %s: human-readable time difference. */
				__( '%s ago', 'speedex' ),
				human_time_diff( (int) $cache['last_modified'], time() )
			)
			: '—';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$purged = isset( $_GET['speedex_purged'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['speedex_purged'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$preloaded = isset( $_GET['speedex_preloaded'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['speedex_preloaded'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$preset_applied = isset( $_GET['speedex_preset'] ) ? sanitize_key( wp_unslash( $_GET['speedex_preset'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$img_action = isset( $_GET['speedex_img_action'] ) ? sanitize_key( wp_unslash( $_GET['speedex_img_action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status count after redirect.
		$img_count = isset( $_GET['speedex_img_count'] ) ? absint( $_GET['speedex_img_count'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$reset_done = isset( $_GET['speedex_reset'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['speedex_reset'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$migrated_flag = isset( $_GET['speedex_migrated'] ) ? sanitize_key( wp_unslash( $_GET['speedex_migrated'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$imported_flag = isset( $_GET['speedex_imported'] ) ? sanitize_key( wp_unslash( $_GET['speedex_imported'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$db_clean_done = isset( $_GET['speedex_db_clean'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['speedex_db_clean'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$innodb_flag = isset( $_GET['speedex_innodb'] ) ? sanitize_key( wp_unslash( $_GET['speedex_innodb'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$orphans_flag = isset( $_GET['speedex_orphans'] ) ? sanitize_key( wp_unslash( $_GET['speedex_orphans'] ) ) : '';

		$toast_message = '';
		$toast_error   = false;
		if ( $reset_done ) {
			$toast_message = __( 'All Speedex settings have been reset to defaults and the cache has been purged.', 'speedex' );
		} elseif ( $purged ) {
			$toast_message = __( 'Speedex page cache purged.', 'speedex' );
		} elseif ( $preloaded ) {
			$toast_message = __( 'Cache preload scheduled in the background.', 'speedex' );
		} elseif ( '' !== $preset_applied ) {
			$toast_message = __( 'Optimization preset applied.', 'speedex' );
		} elseif ( '1' === $migrated_flag ) {
			$toast_message = __( 'Settings imported successfully into Speedex.', 'speedex' );
		} elseif ( '0' === $migrated_flag ) {
			$toast_message = __( 'No compatible settings were found to import.', 'speedex' );
			$toast_error   = true;
		} elseif ( '1' === $imported_flag ) {
			$toast_message = __( 'JSON settings imported successfully.', 'speedex' );
		} elseif ( '0' === $imported_flag ) {
			$toast_message = __( 'Invalid JSON settings payload.', 'speedex' );
			$toast_error   = true;
		} elseif ( $db_clean_done ) {
			$toast_message = __( 'Database cleanup completed.', 'speedex' );
		} elseif ( '1' === $innodb_flag ) {
			$toast_message = __( 'InnoDB conversion completed.', 'speedex' );
		} elseif ( 'confirm' === $innodb_flag ) {
			$toast_message = __( 'Please confirm you have taken a backup before converting tables.', 'speedex' );
			$toast_error   = true;
		} elseif ( '1' === $orphans_flag ) {
			$toast_message = __( 'Selected orphan tables removed.', 'speedex' );
		} elseif ( 'confirm' === $orphans_flag ) {
			$toast_message = __( 'Please confirm you have taken a backup before deleting tables.', 'speedex' );
			$toast_error   = true;
		} elseif ( 'convert' === $img_action ) {
			$toast_message = sprintf(
				/* translators: %d: number of converted files. */
				__( 'Converted %d image file(s) in this batch.', 'speedex' ),
				$img_count
			);
		} elseif ( 'delete' === $img_action ) {
			$toast_message = sprintf(
				/* translators: %d: number of deleted converted files. */
				__( 'Deleted %d Speedex-converted file(s). Original uploads were not touched.', 'speedex' ),
				$img_count
			);
		}
		?>
		<div class="wrap speedex-wrap">
			<!-- Hidden screen-reader H1 ensures WordPress places all admin_notices ABOVE our header card -->
			<h1 class="screen-reader-text"><?php esc_html_e( 'Speedex Settings', 'speedex' ); ?></h1>

			<?php if ( '' !== $toast_message ) : ?>
				<div id="speedex-toast-container" class="speedex-toast-container" aria-live="polite">
					<div class="speedex-toast<?php echo $toast_error ? ' is-error' : ''; ?>" role="status">
						<div class="speedex-toast-body">
							<span class="speedex-toast-icon" aria-hidden="true"><?php echo $toast_error ? '!' : '&#10003;'; ?></span>
							<span class="speedex-toast-text"><?php echo esc_html( $toast_message ); ?></span>
							<button type="button" class="speedex-toast-close" aria-label="<?php esc_attr_e( 'Close', 'speedex' ); ?>">&times;</button>
						</div>
						<div class="speedex-toast-progress" aria-hidden="true"></div>
					</div>
				</div>
			<?php endif; ?>

			<!-- Top Clean Brand Header -->
			<header class="speedex-header">
				<div class="speedex-brand">
					<div class="speedex-logo-box">
						<?php echo $this->get_brand_logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG icon. ?>
					</div>
					<div class="speedex-brand-text">
						<span class="speedex-brand-title">
							<?php esc_html_e( 'Speedex', 'speedex' ); ?>
							<span class="speedex-version">v<?php echo esc_html( SPEEDEX_VERSION ); ?></span>
							<span class="speedex-header-credit"><?php esc_html_e( 'Designed & Developed by WpGit.iR', 'speedex' ); ?></span>
						</span>
						<p class="speedex-brand-subtitle"><?php esc_html_e( 'Free caching and Core Web Vitals optimization for LiteSpeed, Apache, and Nginx.', 'speedex' ); ?></p>
					</div>
				</div>
				<div class="speedex-header-actions">
					<a class="speedex-btn" href="<?php echo esc_url( $psi_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php echo $this->get_icon( 'external' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
						<span><?php esc_html_e( 'PageSpeed Insights', 'speedex' ); ?></span>
					</a>
				</div>
			</header>

			<?php if ( ! empty( $conflicts ) ) : ?>
				<div class="speedex-conflict-banner" role="alert">
					<?php echo $this->get_icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
					<span>
						<strong><?php esc_html_e( 'Speedex:', 'speedex' ); ?></strong>
						<?php esc_html_e( 'Another caching plugin is active alongside Speedex. For better performance and to prevent conflicts, please deactivate your other caching plugins.', 'speedex' ); ?>
						(<?php echo esc_html( implode( ', ', $conflicts ) ); ?>)
					</span>
				</div>
			<?php endif; ?>

			<form id="speedex-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
				<!-- Centered Horizontal Main Navigation Tabs with Inline SVG Icons -->
				<nav class="speedex-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Speedex Sections', 'speedex' ); ?>">
					<?php
					$first = true;
					foreach ( $tabs as $tab_key => $tab_label ) :
						?>
						<button
							type="button"
							role="tab"
							class="speedex-tab-btn<?php echo $first ? ' is-active' : ''; ?>"
							data-tab="<?php echo esc_attr( $tab_key ); ?>"
							aria-selected="<?php echo $first ? 'true' : 'false'; ?>"
						>
							<?php echo $this->get_icon( $tab_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
							<span><?php echo esc_html( $tab_label ); ?></span>
						</button>
						<?php
						$first = false;
					endforeach;
					?>
				</nav>

				<!-- 2-Column Layout: Active Panel + Sticky Side Stats Card -->
				<div class="speedex-layout">
					<main class="speedex-main">
						<!-- Tab: Dashboard -->
						<section class="speedex-panel is-active" data-tab="overview" role="tabpanel">
							<!-- Quick Site Check Card -->
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'cache' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Quick Site Check', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc">
									<?php esc_html_e( 'Inspect your server and get safe optimization recommendations. Nothing changes until you click Apply.', 'speedex' ); ?>
								</p>
								<label class="speedex-confirm-label" style="margin: 0 0 12px;">
									<input id="speedex-check-advanced" type="checkbox" value="1">
									<span><?php esc_html_e( 'Advanced page analysis (fetch homepage & auto-fill exclusions based on Core Web Vitals)', 'speedex' ); ?></span>
								</label>
								<div class="speedex-card-actions">
									<button
										id="speedex-check-site-btn"
										type="button"
										class="speedex-btn speedex-btn-primary"
										data-idle-text="<?php esc_attr_e( 'Check Site', 'speedex' ); ?>"
										data-loading-text="<?php esc_attr_e( 'Checking site...', 'speedex' ); ?>"
										data-done-text="<?php esc_attr_e( 'Re-check Site', 'speedex' ); ?>"
									>
										<?php echo $this->get_icon( 'cache' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
										<span><?php esc_html_e( 'Check Site', 'speedex' ); ?></span>
									</button>
								</div>
								<div id="speedex-check-result" class="speedex-check-result" hidden></div>
							</div>

							<!-- Cache Report Card -->
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'folder' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Cache Report', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc">
									<?php esc_html_e( 'Live summary of pages and compressed files currently stored by Speedex.', 'speedex' ); ?>
									<br>
									<small><?php esc_html_e( 'Live stats refresh automatically every 30 seconds while this tab is open.', 'speedex' ); ?></small>
									<br>
									<small id="speedex-stat-last-preload"><?php echo esc_html( $this->format_last_preload_label() ); ?></small>
								</p>
								<div class="speedex-metrics-grid">
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Cached Files', 'speedex' ); ?></span>
										<span id="speedex-stat-files" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $cache['files'] ) ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Cache Size', 'speedex' ); ?></span>
										<span id="speedex-stat-size" class="speedex-metric-value"><?php echo esc_html( $size_display ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Last Modified', 'speedex' ); ?></span>
										<span id="speedex-stat-modified" class="speedex-metric-value"><?php echo esc_html( $last_modified ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'In Preload Queue', 'speedex' ); ?></span>
										<span id="speedex-stat-queue" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $cache['queue_count'] ) ); ?></span>
									</div>
								</div>
								<div class="speedex-metrics-grid" style="margin-top: 10px;">
									<button type="button" class="speedex-metric-tile speedex-feature-pill" style="display:block;text-align:start;" data-target-tab="media" data-target-subtab="media-convert">
										<span class="speedex-metric-label"><?php esc_html_e( 'Images needing WebP/AVIF', 'speedex' ); ?></span>
										<span id="speedex-stat-needs-convert" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $media_counts['needs_convert'] ) ); ?></span>
									</button>
									<button type="button" class="speedex-metric-tile speedex-feature-pill" style="display:block;text-align:start;" data-target-tab="media" data-target-subtab="media-convert">
										<span class="speedex-metric-label"><?php esc_html_e( 'WebP / AVIF Images', 'speedex' ); ?></span>
										<span id="speedex-stat-modern-format" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $media_counts['modern_format'] ) ); ?></span>
									</button>
									<button type="button" class="speedex-metric-tile speedex-feature-pill" style="display:block;text-align:start;" data-target-tab="database" data-target-subtab="db-innodb">
										<span class="speedex-metric-label"><?php esc_html_e( 'MyISAM Tables (InnoDB)', 'speedex' ); ?></span>
										<span id="speedex-stat-myisam" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $myisam_count ) ); ?></span>
									</button>
									<button type="button" class="speedex-metric-tile speedex-feature-pill" style="display:block;text-align:start;" data-target-tab="database" data-target-subtab="db-orphans">
										<span class="speedex-metric-label"><?php esc_html_e( 'Orphan Tables', 'speedex' ); ?></span>
										<span id="speedex-stat-orphans" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $orphan_count ) ); ?></span>
									</button>
								</div>
							</div>

							<!-- Server Environment Mini Grid (moved right under Cache Report) -->
							<div class="speedex-card">
								<div class="speedex-metrics-grid">
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Web Server', 'speedex' ); ?></span>
										<span class="speedex-metric-value" style="font-size:14px;"><?php echo esc_html( $env['server_label'] ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'PHP Version', 'speedex' ); ?></span>
										<span class="speedex-metric-value" style="font-size:14px;"><?php echo esc_html( $env['php_version'] ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Object Cache', 'speedex' ); ?></span>
										<span class="speedex-metric-value" style="font-size:14px;"><?php echo esc_html( $oc['status_label'] ); ?></span>
									</div>
									<div class="speedex-metric-tile">
										<span class="speedex-metric-label"><?php esc_html_e( 'Conflict Check', 'speedex' ); ?></span>
										<span class="speedex-metric-value" style="font-size:14px;"><?php echo empty( $conflicts ) ? esc_html__( 'No conflicts', 'speedex' ) : esc_html( count( $conflicts ) . ' ' . __( 'detected', 'speedex' ) ); ?></span>
									</div>
								</div>
							</div>

							<!-- Optimizations Status Grid -->
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'overview' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Optimizations', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc">
									<?php esc_html_e( 'Click any item below to jump directly to its settings tab.', 'speedex' ); ?>
								</p>
								<div class="speedex-features-grid">
									<?php foreach ( $features as $f_key => $f_meta ) : ?>
										<?php
										$is_on = ( 'serve_webp_avif' === $f_key )
											? ( ! empty( $values['serve_webp_avif'] ) || ! empty( $values['image_convert_auto'] ) )
											: ! empty( $values[ $f_key ] );
										?>
										<button
											type="button"
											class="speedex-feature-pill<?php echo $is_on ? ' is-on' : ''; ?>"
											data-setting="<?php echo esc_attr( $f_key ); ?>"
											data-target-tab="<?php echo esc_attr( $f_meta['tab'] ); ?>"
											data-target-subtab="<?php echo esc_attr( isset( $f_meta['subtab'] ) ? $f_meta['subtab'] : '' ); ?>"
											data-target-field="<?php echo esc_attr( isset( $f_meta['field'] ) ? $f_meta['field'] : $f_key ); ?>"
										>
											<span><?php echo esc_html( $f_meta['label'] ); ?></span>
											<span class="speedex-feature-state"><?php echo $is_on ? esc_html__( 'Active', 'speedex' ) : esc_html__( 'Off', 'speedex' ); ?></span>
										</button>
									<?php endforeach; ?>
								</div>
							</div>
						</section>

						<!-- Tab: Page Cache -->
						<section class="speedex-panel" data-tab="cache" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'cache' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Page Cache', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Pages are generated once and served as ready-to-deliver files for maximum speed.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'page_cache', __( 'Enable Page Cache', 'speedex' ), __( 'Serve cached HTML pages for faster TTFB. Cart, checkout, and account pages are always excluded.', 'speedex' ), $values );
								$this->render_segmented(
									'server_mode',
									__( 'Web Server Mode', 'speedex' ),
									__( 'Auto: detects server automatically. LiteSpeed: native X-LiteSpeed headers. Apache: .htaccess rules. Nginx: ready config snippet. PHP: portable fallback.', 'speedex' ),
									array(
										'auto'      => __( 'Auto', 'speedex' ),
										'litespeed' => 'LiteSpeed',
										'apache'    => 'Apache',
										'nginx'     => 'Nginx',
										'php'       => 'PHP',
									),
									$values,
									'page_cache'
								);
								$this->render_toggle( 'cache_mobile', __( 'Separate Mobile Cache', 'speedex' ), __( 'Store separate cache files for mobile visitors.', 'speedex' ), $values );
								$this->render_toggle( 'cache_logged_in', __( 'Cache for Logged-In Users', 'speedex' ), __( 'Serve separate user-scoped cache files for logged-in members.', 'speedex' ), $values );
								$this->render_toggle( 'cache_preload', __( 'Cache Preload', 'speedex' ), __( 'Warm public pages in bounded batches after purge.', 'speedex' ), $values );
								$this->render_toggle( 'prefetch_links', __( 'Instant Link Prefetch (Hover)', 'speedex' ), __( 'Preload internal links on hover or touch so navigating between cached pages feels instant.', 'speedex' ), $values );
								$this->render_toggle( 'cache_samples', __( 'Show Cache Timing Header', 'speedex' ), __( 'Emit a lightweight Server-Timing header (hit or miss) so you can inspect cache behavior in browser DevTools.', 'speedex' ), $values );
								$this->render_number( 'cache_lifespan', __( 'Cache Lifespan (hours)', 'speedex' ), 1, 720, $values, 'page_cache' );
								?>
							</div>

							<div class="speedex-card" data-show-when="page_cache">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'orphans' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Exclusions', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Pages, cookies, and visitors that should never receive a cached response.', 'speedex' ); ?></p>
								<?php
								$this->render_textarea( 'cache_exclude_urls', __( 'Excluded URLs', 'speedex' ), __( 'One path per line. Cart, checkout, account, feeds, and REST API are always excluded.', 'speedex' ), "/dashboard/\n/custom-path/", $values, 'page_cache' );
								$this->render_textarea( 'cache_exclude_cookies', __( 'Never-Cache Cookies', 'speedex' ), __( 'Visitors holding any of these cookies bypass cache (one per line).', 'speedex' ), "dark_mode\ncustom_session", $values, 'page_cache' );
								$this->render_textarea( 'cache_exclude_user_agents', __( 'Excluded User Agents', 'speedex' ), __( 'Part of the User-Agent string to bypass cache (one per line).', 'speedex' ), "facebookexternalhit\nWhatsApp", $values, 'page_cache' );
								?>
							</div>

							<div class="speedex-card" data-show-when="page_cache">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'cdn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Cookies & Parameters', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Cookies and tracking query strings that should not prevent caching.', 'speedex' ); ?></p>
								<?php
								$this->render_textarea( 'cache_ignore_cookies', __( 'Ignored Cookies', 'speedex' ), __( 'Pages setting these cookies remain cacheable (one per line).', 'speedex' ), 'viewed_cookie', $values, 'page_cache' );
								$this->render_textarea( 'cache_ignored_params', __( 'Ignored Query Parameters', 'speedex' ), __( 'Tracking parameters that still serve the cached page (one per line).', 'speedex' ), "utm_source\nutm_medium\nfbclid", $values, 'page_cache' );
								$this->render_textarea( 'cache_pagination_params', __( 'Cached Pagination Parameters', 'speedex' ), __( 'Numeric pagination query parameters cached separately (e.g. ?pg=2). They refresh lazily on visit without flooding Preload (one per line).', 'speedex' ), "pg\npage\npaged\nproduct-page\ncpage", $values, 'page_cache' );
								?>
							</div>
						</section>

						<!-- Tab: CSS & JavaScript -->
						<section class="speedex-panel" data-tab="assets" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'assets' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'CSS Optimization', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Optimize HTML and stylesheet files enqueued by WordPress.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'minify_html', __( 'Minify HTML', 'speedex' ), __( 'Strip redundant whitespace while preserving code and pre blocks.', 'speedex' ), $values );
								$this->render_toggle( 'minify_css', __( 'Minify CSS', 'speedex' ), __( 'Compress CSS files safely without touching already minified files.', 'speedex' ), $values );
								$this->render_textarea( 'minify_css_exclude', __( 'Minify CSS Exclusions', 'speedex' ), __( 'Style handle or partial file URL (one per line).', 'speedex' ), "elementor-frontend\n/plugins/some-plugin/", $values, 'minify_css' );
								$this->render_toggle( 'combine_css', __( 'Combine CSS', 'speedex' ), __( 'Merge compatible local stylesheets to reduce HTTP requests.', 'speedex' ), $values );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'clean' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Remove Unused CSS', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Deliver only the CSS rules used on each page before first paint.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'rucss', __( 'Remove Unused CSS (RUCSS)', 'speedex' ), __( 'Prune or defer unused CSS rules to eliminate render-blocking styles.', 'speedex' ), $values );
								$this->render_segmented(
									'rucss_behavior',
									__( 'Unused CSS Behavior', 'speedex' ),
									__( 'On Interaction: waits for user input. Async: loads non-blocking right after download. Remove: drops unused stylesheets completely.', 'speedex' ),
									array(
										'delay'  => __( 'On Interaction', 'speedex' ),
										'async'  => __( 'Async', 'speedex' ),
										'remove' => __( 'Remove', 'speedex' ),
									),
									$values,
									'rucss'
								);
								$this->render_textarea( 'rucss_exclude', __( 'Excluded Stylesheets', 'speedex' ), __( 'Files kept intact and loaded normally (one handle or URL fragment per line).', 'speedex' ), "chat.css\n/plugins/some-plugin/", $values, 'rucss' );
								$this->render_textarea( 'rucss_safelist', __( 'Safelist Selectors', 'speedex' ), __( 'Dynamic selectors added by JS (modals, menus, sliders) that must always remain.', 'speedex' ), ".menu-open\n.modal*", $values, 'rucss' );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'assets' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'JavaScript Optimization', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Compress, defer, and delay scripts to improve INP and Total Blocking Time.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'minify_js', __( 'Minify JavaScript', 'speedex' ), __( 'Conservatively compress JS without breaking syntax.', 'speedex' ), $values );
								$this->render_textarea( 'minify_js_exclude', __( 'Minify JS Exclusions', 'speedex' ), __( 'Script handle or partial URL (one per line).', 'speedex' ), "jquery-core\n/plugins/some-plugin/", $values, 'minify_js' );
								$this->render_toggle( 'combine_js', __( 'Combine JavaScript', 'speedex' ), __( 'Merge eligible JS scripts safely.', 'speedex' ), $values );
								$this->render_toggle( 'defer_js', __( 'Defer JavaScript', 'speedex' ), __( 'Execute scripts after HTML parsing completes.', 'speedex' ), $values );
								$this->render_textarea( 'defer_js_exclude', __( 'Defer Exclusions', 'speedex' ), __( 'Script handle or URL that must run immediately (one per line).', 'speedex' ), "jquery-core\n/plugins/some-plugin/", $values, 'defer_js' );
								$this->render_toggle( 'delay_js', __( 'Delay JavaScript Until Interaction', 'speedex' ), __( 'Wait for first user interaction (scroll, click, keypress) before loading scripts.', 'speedex' ), $values );
								$this->render_textarea( 'delay_js_exclude', __( 'Delay Exclusions', 'speedex' ), __( 'Scripts or inline snippets that must never be delayed (one per line).', 'speedex' ), "jquery.min.js\njquery-ui-core", $values, 'delay_js' );
								$this->render_textarea( 'delay_selected', __( 'Delay Only Selected Scripts', 'speedex' ), __( 'Optional: list specific script handles or URL fragments to delay (leave empty to delay all non-excluded scripts).', 'speedex' ), "googletagmanager\nclarity", $values, 'delay_js' );
								$this->render_segmented(
									'delay_selected_scope',
									__( 'Selected Scripts Scope', 'speedex' ),
									__( 'Choose whether the selected-scripts rule applies only on the homepage or across the entire site.', 'speedex' ),
									array(
										'home' => __( 'Homepage only', 'speedex' ),
										'site' => __( 'Entire site', 'speedex' ),
									),
									$values,
									'delay_js'
								);
								?>
							</div>
						</section>

						<!-- Tab: Media (vertical sub-tabs with SVG icons) -->
						<section class="speedex-panel" data-tab="media" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-subtabs-layout">
									<div class="speedex-subtabs-nav" role="tablist">
										<button type="button" class="speedex-subtab-btn is-active" role="tab" data-subtab="media-lazy" aria-selected="true">
											<?php echo $this->get_icon( 'lazy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Lazy Load', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="media-cdn" aria-selected="false">
											<?php echo $this->get_icon( 'cdn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Modern Images & CDN', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="media-convert" aria-selected="false">
											<?php echo $this->get_icon( 'convert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'WebP / AVIF Converter', 'speedex' ); ?></span>
										</button>
									</div>
									<div>
										<div class="speedex-subpanel is-active" data-subtab="media-lazy">
											<?php
											$this->render_toggle( 'lazy_load_images', __( 'Lazy Load Images', 'speedex' ), __( 'Defer offscreen images using IntersectionObserver.', 'speedex' ), $values );
											$this->render_toggle( 'lazy_load_iframes', __( 'Lazy Load Iframes', 'speedex' ), __( 'Defer offscreen embeds and maps.', 'speedex' ), $values );
											$this->render_toggle( 'lazy_load_backgrounds', __( 'Lazy Load CSS Backgrounds', 'speedex' ), __( 'Defer inline background-image URLs.', 'speedex' ), $values );
											$this->render_toggle( 'youtube_facade', __( 'YouTube Facade', 'speedex' ), __( 'Replace heavy YouTube iframes with a click-to-play preview.', 'speedex' ), $values );
											$this->render_number( 'lazy_load_exclude_first', __( 'Exclude First N Images', 'speedex' ), 0, 20, $values, 'lazy_load_images' );
											$this->render_textarea( 'lazy_load_exclude', __( 'Lazy Load Exclusions', 'speedex' ), __( 'Filename, class (.hero), or attribute fragment to skip lazy loading (one per line).', 'speedex' ), "logo.webp\n.hero-banner", $values, 'lazy_load_images' );
											?>
										</div>
										<div class="speedex-subpanel" data-subtab="media-cdn" hidden>
											<?php
											$this->render_toggle( 'serve_webp_avif', __( 'Serve WebP / AVIF Siblings', 'speedex' ), __( 'Automatically serve smaller sibling files when accepted by the browser.', 'speedex' ), $values );
											$this->render_toggle( 'cdn_enabled', __( 'Enable CDN Rewriting', 'speedex' ), __( 'Rewrite static asset URLs to your pull-zone CDN domain.', 'speedex' ), $values );
											$this->render_text( 'cdn_url', __( 'CDN URL', 'speedex' ), 'https://cdn.example.com', $values, 'cdn_enabled' );
											?>
										</div>
										<div class="speedex-subpanel" data-subtab="media-convert" hidden>
											<div class="speedex-metrics-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 14px;">
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'Images needing WebP/AVIF', 'speedex' ); ?></span>
													<span id="speedex-media-stat-needs" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $media_counts['needs_convert'] ) ); ?></span>
												</div>
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'WebP / AVIF Images', 'speedex' ); ?></span>
													<span id="speedex-media-stat-modern" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( (int) $media_counts['modern_format'] ) ); ?></span>
												</div>
											</div>
											<?php
											$this->render_toggle( 'image_convert_auto', __( 'Auto-Convert on Upload', 'speedex' ), __( 'Convert new JPG/JPEG/PNG uploads while keeping originals intact.', 'speedex' ), $values );
											$this->render_segmented(
												'image_convert_format',
												__( 'Target Format', 'speedex' ),
												__( 'WebP: widest browser support and fast encoding. AVIF: smaller file sizes, slightly slower encoding.', 'speedex' ),
												array(
													'webp' => 'WebP',
													'avif' => 'AVIF',
												),
												$values
											);
											$this->render_number( 'image_convert_quality', __( 'Conversion Quality', 'speedex' ), 60, 100, $values );
											$this->render_toggle( 'image_convert_skip_larger', __( 'Skip Larger Outputs', 'speedex' ), __( 'Automatically discard converted files larger than the original.', 'speedex' ), $values );
											$convert_batch_url = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_bulk_convert_images' ), self::IMPORT_NONCE_ACTION );
											$delete_batch_url  = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_bulk_delete_images' ), self::IMPORT_NONCE_ACTION );
											?>
											<div class="speedex-card-actions" style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--sx-border);">
												<a id="speedex-convert-images-btn" class="speedex-btn speedex-btn-primary" href="<?php echo esc_url( $convert_batch_url ); ?>">
													<?php echo $this->get_icon( 'convert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
													<span><?php esc_html_e( 'Convert Existing Images (Batch of 20)', 'speedex' ); ?></span>
												</a>
												<a id="speedex-delete-images-btn" class="speedex-btn" href="<?php echo esc_url( $delete_batch_url ); ?>">
													<?php echo $this->get_icon( 'clean' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
													<span><?php esc_html_e( 'Delete Speedex-Converted Files', 'speedex' ); ?></span>
												</a>
											</div>
											<p class="speedex-field-desc" style="margin-top: 8px;"><?php esc_html_e( 'Only files generated by Speedex are tracked and removed; manually uploaded media files are never deleted.', 'speedex' ); ?></p>
										</div>
									</div>
								</div>
							</div>
						</section>

						<!-- Tab: Loading Priority -->
						<section class="speedex-panel" data-tab="priority" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'priority' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Above the Fold', 'speedex' ); ?></h2>
								</div>
								<?php
								$this->render_toggle( 'perf_hints', __( 'Performance Hints (LCP)', 'speedex' ), __( 'Discover and preload above-the-fold LCP images.', 'speedex' ), $values );
								$this->render_toggle( 'product_gallery_lcp', __( 'WooCommerce Gallery LCP Boost', 'speedex' ), __( 'Set fetchpriority="high" on the first product gallery image.', 'speedex' ), $values );
								$this->render_toggle( 'add_missing_dimensions', __( 'Add Missing Dimensions (CLS)', 'speedex' ), __( 'Inject width and height on local images lacking explicit dimensions.', 'speedex' ), $values );
								$this->render_toggle( 'font_display_swap', __( 'Font Display Swap', 'speedex' ), __( 'Add font-display: swap to @font-face declarations.', 'speedex' ), $values );
								$this->render_toggle( 'font_display_swap_external', __( 'Force Swap in Local Font Stylesheets', 'speedex' ), __( 'Patch local icon and webfont CSS files (e.g. TTF/WOFF2) with font-display: swap to eliminate invisible text warnings.', 'speedex' ), $values );
								$this->render_toggle( 'disable_google_fonts', __( 'Disable Google Fonts', 'speedex' ), __( 'Remove external Google Fonts links.', 'speedex' ), $values );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'cdn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Resource Hints', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Only add external domains used on most pages.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'remove_unused_preconnect', __( 'Remove Unused Preconnect Hints', 'speedex' ), __( 'Automatically skip preconnect hints for delayed third-party scripts (such as Google Tag Manager) when Delay JavaScript is active.', 'speedex' ), $values );
								$this->render_textarea( 'preconnect_domains', __( 'Preconnect Domains', 'speedex' ), __( 'Important origins such as fonts or CDN (one URL per line).', 'speedex' ), "https://fonts.gstatic.com\nhttps://cdn.example.com", $values );
								$this->render_textarea( 'dns_prefetch_domains', __( 'DNS Prefetch Domains', 'speedex' ), __( 'Lower-priority third-party origins (one URL per line).', 'speedex' ), 'https://www.googletagmanager.com', $values );
								$this->render_textarea( 'preload_fonts', __( 'Preload Font Files (WOFF2)', 'speedex' ), __( 'Direct URLs to critical WOFF2 fonts used above the fold to reduce text flash and layout shift (one URL per line).', 'speedex' ), "https://example.com/wp-content/themes/theme/fonts/main.woff2", $values );
								?>
							</div>
						</section>

						<!-- Tab: Database (vertical sub-tabs with SVG icons) -->
						<section class="speedex-panel" data-tab="database" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-subtabs-layout">
									<div class="speedex-subtabs-nav" role="tablist">
										<button type="button" class="speedex-subtab-btn is-active" role="tab" data-subtab="db-clean" aria-selected="true">
											<?php echo $this->get_icon( 'clean' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Cleanup', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="db-innodb" aria-selected="false">
											<?php echo $this->get_icon( 'innodb' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'InnoDB Converter', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="db-orphans" aria-selected="false">
											<?php echo $this->get_icon( 'orphans' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Orphan Tables', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="db-backup" aria-selected="false">
											<?php echo $this->get_icon( 'backup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Backup & Restore', 'speedex' ); ?></span>
										</button>
									</div>
									<div>
										<div class="speedex-subpanel is-active" data-subtab="db-clean">
											<?php
											global $wpdb;
											$db_opt    = new DatabaseOptimizer( $wpdb, $this->settings );
											$db_counts = $db_opt->get_summary( (int) $this->settings->get( 'db_keep_revisions', 0 ) );
											$clean_all = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_db_clean&task=all' ), self::DB_CLEAN_NONCE_ACTION );
											$clean_map = array(
												'revisions'          => array( __( 'Post Revisions', 'speedex' ), __( 'Remove old post revisions.', 'speedex' ), (int) $db_counts['revisions'] ),
												'auto_drafts'        => array( __( 'Auto-Drafts', 'speedex' ), __( 'Remove unused auto-drafts.', 'speedex' ), (int) $db_counts['auto_drafts'] ),
												'trashed_posts'      => array( __( 'Trashed Posts', 'speedex' ), __( 'Delete trashed posts permanently.', 'speedex' ), (int) $db_counts['trashed_posts'] ),
												'orphan_postmeta'    => array( __( 'Orphan Post Meta', 'speedex' ), __( 'Remove postmeta entries with no parent post.', 'speedex' ), (int) $db_counts['orphan_postmeta'] ),
												'spam_comments'      => array( __( 'Spam Comments', 'speedex' ), __( 'Remove spam comments.', 'speedex' ), (int) $db_counts['spam_comments'] ),
												'trashed_comments'   => array( __( 'Trashed Comments', 'speedex' ), __( 'Remove trashed comments.', 'speedex' ), (int) $db_counts['trashed_comments'] ),
												'trackbacks'         => array( __( 'Trackbacks / Pingbacks', 'speedex' ), __( 'Remove trackback and pingback comments.', 'speedex' ), (int) $db_counts['trackbacks'] ),
												'expired_transients' => array( __( 'Expired Transients', 'speedex' ), __( 'Remove expired temporary options.', 'speedex' ), (int) $db_counts['expired_transients'] ),
												'all_transients'     => array( __( 'All Transients', 'speedex' ), __( 'Remove all temporary transient options.', 'speedex' ), (int) $db_counts['all_transients'] ),
												'optimize'           => array( __( 'Optimize Tables', 'speedex' ), __( 'Defragment WordPress database tables.', 'speedex' ), 0 ),
											);
											$total_db_items = (int) $db_counts['revisions'] + (int) $db_counts['auto_drafts'] + (int) $db_counts['trashed_posts'] + (int) $db_counts['orphan_postmeta'] + (int) $db_counts['spam_comments'] + (int) $db_counts['trashed_comments'] + (int) $db_counts['trackbacks'] + (int) $db_counts['expired_transients'] + (int) $db_counts['all_transients'];
											?>
											<div class="speedex-warning-box">
												<?php esc_html_e( 'Deletion is permanent. Always download a SQL backup before running database cleanup.', 'speedex' ); ?>
											</div>
											<div class="speedex-cleanup-grid">
												<a class="speedex-cleanup-card" href="<?php echo esc_url( $clean_all ); ?>">
													<span>
														<span class="speedex-cleanup-title"><?php esc_html_e( 'Clean All', 'speedex' ); ?></span>
														<span class="speedex-cleanup-desc"><?php esc_html_e( 'Run all cleanup tasks and optimize tables.', 'speedex' ); ?></span>
													</span>
													<span class="speedex-count-pill<?php echo $total_db_items > 0 ? ' has-items' : ''; ?>"><?php echo esc_html( number_format_i18n( $total_db_items ) ); ?></span>
												</a>
												<?php foreach ( $clean_map as $c_key => $c_meta ) : ?>
													<?php $c_url = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_db_clean&task=' . rawurlencode( $c_key ) ), self::DB_CLEAN_NONCE_ACTION ); ?>
													<a class="speedex-cleanup-card" href="<?php echo esc_url( $c_url ); ?>">
														<span>
															<span class="speedex-cleanup-title"><?php echo esc_html( $c_meta[0] ); ?></span>
															<span class="speedex-cleanup-desc"><?php echo esc_html( $c_meta[1] ); ?></span>
														</span>
														<?php if ( 'optimize' !== $c_key ) : ?>
															<span class="speedex-count-pill<?php echo $c_meta[2] > 0 ? ' has-items' : ''; ?>"><?php echo esc_html( number_format_i18n( $c_meta[2] ) ); ?></span>
														<?php endif; ?>
													</a>
												<?php endforeach; ?>
											</div>
											<?php
											$this->render_number( 'db_keep_revisions', __( 'Keep Latest Revisions', 'speedex' ), 0, 100, $values );
											$this->render_segmented(
												'db_schedule',
												__( 'Automatic Cleanup Schedule', 'speedex' ),
												__( 'Off: manual only. Daily / Weekly / Monthly: runs enabled cleanup tasks automatically in the background.', 'speedex' ),
												array(
													'off'     => __( 'Off', 'speedex' ),
													'daily'   => __( 'Daily', 'speedex' ),
													'weekly'  => __( 'Weekly', 'speedex' ),
													'monthly' => __( 'Monthly', 'speedex' ),
												),
												$values
											);
											$this->render_toggle( 'db_clean_revisions', __( 'Include Post Revisions in Schedule', 'speedex' ), __( 'Remove old post revisions during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_clean_auto_drafts', __( 'Include Auto-Drafts in Schedule', 'speedex' ), __( 'Remove unused auto-draft posts during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_clean_trashed_posts', __( 'Include Trashed Posts in Schedule', 'speedex' ), __( 'Remove trashed posts during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_clean_spam_comments', __( 'Include Spam Comments in Schedule', 'speedex' ), __( 'Remove spam comments during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_clean_trashed_comments', __( 'Include Trashed Comments in Schedule', 'speedex' ), __( 'Remove trashed comments during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_clean_expired_transients', __( 'Include Expired Transients in Schedule', 'speedex' ), __( 'Remove expired transients during automatic cleanup.', 'speedex' ), $values );
											$this->render_toggle( 'db_optimize_tables', __( 'Include Table Optimization in Schedule', 'speedex' ), __( 'Run OPTIMIZE TABLE during scheduled cleanup.', 'speedex' ), $values );
											?>
										</div>
										<div class="speedex-subpanel" data-subtab="db-innodb" hidden>
											<?php $myisam_tables = $db_opt->get_myisam_tables(); ?>
											<div class="speedex-metrics-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 14px;">
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'MyISAM Tables (InnoDB)', 'speedex' ); ?></span>
													<span id="speedex-innodb-stat-count" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( count( $myisam_tables ) ) ); ?></span>
												</div>
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'InnoDB Support', 'speedex' ); ?></span>
													<span class="speedex-metric-value" style="font-size:15px;"><?php echo $db_opt->supports_innodb() ? esc_html__( 'Available', 'speedex' ) : esc_html__( 'Unavailable', 'speedex' ); ?></span>
												</div>
											</div>
											<div class="speedex-warning-box">
												<?php esc_html_e( 'Converting MyISAM tables to InnoDB can improve concurrency on busy sites. Always download a SQL backup first.', 'speedex' ); ?>
											</div>
											<?php if ( empty( $myisam_tables ) ) : ?>
												<p class="speedex-card-desc"><?php esc_html_e( 'All WordPress tables are already using InnoDB.', 'speedex' ); ?></p>
											<?php else : ?>
												<label class="speedex-confirm-label">
													<input form="speedex-db-innodb-form" type="checkbox" name="backup_confirmed" value="1" class="speedex-backup-confirm-check" data-controls-btn="speedex-innodb-all-btn" data-controls-selector=".speedex-innodb-btn">
													<span><?php esc_html_e( 'I have taken a backup and I am sure I want to perform this action.', 'speedex' ); ?></span>
												</label>
												<p>
													<button form="speedex-db-innodb-form" id="speedex-innodb-all-btn" type="submit" name="table_name" value="__all__" class="speedex-btn speedex-btn-primary" disabled>
														<?php esc_html_e( 'Convert All to InnoDB', 'speedex' ); ?>
													</button>
												</p>
												<div class="speedex-table-wrap">
												<table class="speedex-table-list">
													<thead>
														<tr>
															<th><?php esc_html_e( 'Table', 'speedex' ); ?></th>
															<th><?php esc_html_e( 'Rows', 'speedex' ); ?></th>
															<th><?php esc_html_e( 'Size', 'speedex' ); ?></th>
															<th><?php esc_html_e( 'Action', 'speedex' ); ?></th>
														</tr>
													</thead>
													<tbody>
														<?php foreach ( $myisam_tables as $tbl ) : ?>
															<tr>
																<td><code><?php echo esc_html( $tbl['name'] ); ?></code></td>
																<td><?php echo esc_html( number_format_i18n( (int) $tbl['rows'] ) ); ?></td>
																<td><?php echo esc_html( size_format( (int) $tbl['size_bytes'], 1 ) ); ?></td>
																<td>
																	<button form="speedex-db-innodb-form" type="submit" name="table_name" value="<?php echo esc_attr( $tbl['name'] ); ?>" class="speedex-btn speedex-innodb-btn" disabled>
																		<?php esc_html_e( 'Convert', 'speedex' ); ?>
																	</button>
																</td>
															</tr>
														<?php endforeach; ?>
													</tbody>
												</table>
												</div>
											<?php endif; ?>
										</div>
										<div class="speedex-subpanel" data-subtab="db-orphans" hidden>
											<?php
											$known_orphans   = isset( $orphan_groups['known_deleted'] ) ? $orphan_groups['known_deleted'] : array();
											$unknown_orphans = isset( $orphan_groups['unknown'] ) ? $orphan_groups['unknown'] : array();
											?>
											<div class="speedex-metrics-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom: 14px;">
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'Known Deleted Plugins', 'speedex' ); ?></span>
													<span id="speedex-orphan-stat-count" class="speedex-metric-value"><?php echo esc_html( number_format_i18n( count( $known_orphans ) ) ); ?></span>
												</div>
												<div class="speedex-metric-tile">
													<span class="speedex-metric-label"><?php esc_html_e( 'Unrecognized Custom Tables', 'speedex' ); ?></span>
													<span class="speedex-metric-value"><?php echo esc_html( number_format_i18n( count( $unknown_orphans ) ) ); ?></span>
												</div>
											</div>
											<div class="speedex-warning-box">
												<?php esc_html_e( 'WordPress core tables and all installed plugins (active and inactive) are always protected. Always download a SQL backup before dropping tables.', 'speedex' ); ?>
											</div>
											<?php $this->render_toggle( 'db_orphan_scan_enabled', __( 'Enable Orphan Table Scanner', 'speedex' ), __( 'Scan tables left behind by deleted plugins.', 'speedex' ), $values ); ?>
											<?php if ( empty( $known_orphans ) ) : ?>
												<p class="speedex-card-desc" style="margin-top: 12px;" data-show-when="db_orphan_scan_enabled"><?php esc_html_e( 'No confirmed deleted-plugin tables detected.', 'speedex' ); ?></p>
											<?php else : ?>
												<div data-show-when="db_orphan_scan_enabled">
													<label class="speedex-confirm-label">
														<input form="speedex-db-orphans-form" type="checkbox" name="backup_confirmed" value="1" class="speedex-backup-confirm-check" data-controls-btn="speedex-orphan-btn" data-controls-selector=".speedex-orphan-btn">
														<span><?php esc_html_e( 'I have taken a backup and I am sure I want to perform this action.', 'speedex' ); ?></span>
													</label>
													<p>
														<button form="speedex-db-orphans-form" id="speedex-orphan-btn" type="submit" name="orphan_table" value="__selected__" class="speedex-btn" disabled><?php esc_html_e( 'Delete Selected Orphan Tables', 'speedex' ); ?></button>
													</p>
													<div class="speedex-table-wrap">
														<table class="speedex-table-list">
															<thead>
																<tr>
																	<th><?php esc_html_e( 'Select', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Table', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Rows', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Size', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Action', 'speedex' ); ?></th>
																</tr>
															</thead>
															<tbody>
																<?php foreach ( $known_orphans as $o_tbl ) : ?>
																	<tr>
																		<td><input form="speedex-db-orphans-form" type="checkbox" name="orphan_tables[]" value="<?php echo esc_attr( $o_tbl['name'] ); ?>"></td>
																		<td><code><?php echo esc_html( $o_tbl['name'] ); ?></code></td>
																		<td><?php echo esc_html( number_format_i18n( (int) $o_tbl['rows'] ) ); ?></td>
																		<td><?php echo esc_html( size_format( (int) $o_tbl['size_bytes'], 1 ) ); ?></td>
																		<td>
																			<button form="speedex-db-orphans-form" type="submit" name="orphan_table" value="<?php echo esc_attr( $o_tbl['name'] ); ?>" class="speedex-btn speedex-orphan-btn" disabled>
																				<?php esc_html_e( 'Delete', 'speedex' ); ?>
																			</button>
																		</td>
																	</tr>
																<?php endforeach; ?>
															</tbody>
														</table>
													</div>
												</div>
											<?php endif; ?>
											<?php if ( ! empty( $unknown_orphans ) ) : ?>
												<div data-show-when="db_orphan_scan_enabled" style="margin-top: 18px;">
													<p class="speedex-card-desc">
														<strong><?php esc_html_e( 'Protected / Unrecognized Tables (Read-Only)', 'speedex' ); ?></strong> —
														<?php esc_html_e( 'These tables may belong to custom code, themes, or active plugins and cannot be deleted blindly from here.', 'speedex' ); ?>
													</p>
													<div class="speedex-table-wrap">
														<table class="speedex-table-list">
															<thead>
																<tr>
																	<th><?php esc_html_e( 'Table', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Rows', 'speedex' ); ?></th>
																	<th><?php esc_html_e( 'Size', 'speedex' ); ?></th>
																</tr>
															</thead>
															<tbody>
																<?php foreach ( $unknown_orphans as $u_tbl ) : ?>
																	<tr>
																		<td><code><?php echo esc_html( $u_tbl['name'] ); ?></code></td>
																		<td><?php echo esc_html( number_format_i18n( (int) $u_tbl['rows'] ) ); ?></td>
																		<td><?php echo esc_html( size_format( (int) $u_tbl['size_bytes'], 1 ) ); ?></td>
																	</tr>
																<?php endforeach; ?>
															</tbody>
														</table>
													</div>
												</div>
											<?php endif; ?>
										</div>
										<div class="speedex-subpanel" data-subtab="db-backup" hidden>
											<p class="speedex-card-desc"><?php esc_html_e( 'Download a phpMyAdmin-compatible .sql backup directly to your computer before making database changes.', 'speedex' ); ?></p>
											<a class="speedex-btn speedex-btn-primary" href="<?php echo esc_url( $backup_url ); ?>">
												<?php echo $this->get_icon( 'backup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
												<span><?php esc_html_e( 'Download SQL Backup', 'speedex' ); ?></span>
											</a>
										</div>
									</div>
								</div>
							</div>
						</section>

						<!-- Tab: WordPress & Server -->
						<section class="speedex-panel" data-tab="tweaks" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'cache' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Browser Cache & Compression', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Prevent returning visitors from re-downloading static assets.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'browser_cache', __( 'Browser Cache', 'speedex' ), __( 'Add long-lived cache headers for CSS, JS, images, and fonts.', 'speedex' ), $values );
								$this->render_toggle( 'compression', __( 'Gzip / Brotli Compression', 'speedex' ), __( 'Compress HTML, CSS, and JS responses before transfer.', 'speedex' ), $values );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Heartbeat Control', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Reduce periodic background admin-ajax requests sent by WordPress.', 'speedex' ); ?></p>
								<?php
								$hb_choices = array(
									'default' => __( 'Default', 'speedex' ),
									'reduce'  => __( 'Every 2 min', 'speedex' ),
									'disable' => __( 'Off', 'speedex' ),
								);
								$this->render_segmented( 'heartbeat_admin', __( 'Dashboard', 'speedex' ), __( 'Periodic requests in WordPress admin screens.', 'speedex' ), $hb_choices, $values );
								$this->render_segmented( 'heartbeat_editor', __( 'Editor', 'speedex' ), __( 'Autosave and post-lock depend on Heartbeat; disabling is not recommended.', 'speedex' ), $hb_choices, $values );
								$this->render_segmented( 'heartbeat_frontend', __( 'Frontend', 'speedex' ), __( 'Usually only needed when a plugin uses it on the frontend.', 'speedex' ), $hb_choices, $values );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'tweaks' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'WordPress Cleanup', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Disable unnecessary scripts, styles, and front-end overhead.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'disable_emojis', __( 'Disable Emojis', 'speedex' ), __( 'Remove WordPress core emoji scripts and styles.', 'speedex' ), $values );
								$this->render_toggle( 'disable_dashicons', __( 'Disable Dashicons for Guests', 'speedex' ), __( 'Unload Dashicons on the front-end for logged-out visitors.', 'speedex' ), $values );
								$this->render_toggle( 'disable_embeds', __( 'Disable Embeds', 'speedex' ), __( 'Remove wp-embed and oEmbed discovery tags.', 'speedex' ), $values );
								$this->render_toggle( 'remove_jquery_migrate', __( 'Remove jQuery Migrate', 'speedex' ), __( 'Remove jquery-migrate on the front-end only.', 'speedex' ), $values );
								$this->render_toggle( 'disable_password_strength', __( 'Disable Password Strength Meter', 'speedex' ), __( 'Unload the heavy zxcvbn script outside profile screens.', 'speedex' ), $values );
								$this->render_toggle( 'disable_global_styles', __( 'Disable Global Styles', 'speedex' ), __( 'Remove theme.json global styles if unused.', 'speedex' ), $values );
								$this->render_toggle( 'separate_block_assets', __( 'Load Block Styles Separately', 'speedex' ), __( 'Only enqueue CSS for blocks rendered on the current page.', 'speedex' ), $values );
								$this->render_toggle( 'disable_google_maps', __( 'Disable Google Maps API', 'speedex' ), __( 'Dequeue Google Maps JS scripts (iframes are untouched).', 'speedex' ), $values );
								$this->render_toggle( 'woo_disable_scripts', __( 'Load Shop Assets Only on Shop Pages', 'speedex' ), __( 'Unload store styles and scripts outside shop, product, cart, checkout, and account pages.', 'speedex' ), $values );
								$this->render_toggle( 'woo_disable_cart_fragments', __( 'Disable WooCommerce Cart Fragments', 'speedex' ), __( 'Unload wc-cart-fragments outside cart/checkout pages.', 'speedex' ), $values );
								?>
							</div>

							<div class="speedex-card">
								<div class="speedex-card-head">
									<span class="speedex-card-icon"><?php echo $this->get_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
									<h2><?php esc_html_e( 'Headers, Feeds & XML-RPC', 'speedex' ); ?></h2>
								</div>
								<p class="speedex-card-desc"><?php esc_html_e( 'Close unnecessary head links and legacy endpoints.', 'speedex' ); ?></p>
								<?php
								$this->render_toggle( 'hide_wp_version', __( 'Hide WordPress Version', 'speedex' ), __( 'Remove the generator meta tag.', 'speedex' ), $values );
								$this->render_toggle( 'remove_rsd_link', __( 'Remove RSD Link', 'speedex' ), __( 'Remove legacy Really Simple Discovery link tag.', 'speedex' ), $values );
								$this->render_toggle( 'remove_shortlink', __( 'Remove Shortlink', 'speedex' ), __( 'Remove ?p=123 shortlink header and HTML tag.', 'speedex' ), $values );
								$this->render_toggle( 'remove_feed_links', __( 'Remove Feed Links', 'speedex' ), __( 'Remove RSS feed discovery links from HTML head.', 'speedex' ), $values );
								$this->render_toggle( 'disable_rss_feeds', __( 'Disable RSS Feeds', 'speedex' ), __( 'Redirect default RSS/Atom feeds back to the parent page.', 'speedex' ), $values );
								$this->render_toggle( 'disable_xmlrpc', __( 'Disable XML-RPC', 'speedex' ), __( 'Block XML-RPC requests for better security and lower load.', 'speedex' ), $values );
								$this->render_toggle( 'disable_self_pingbacks', __( 'Disable Self-Pingbacks', 'speedex' ), __( 'Stop internal pingbacks to your own site.', 'speedex' ), $values );
								?>
							</div>
						</section>

						<!-- Tab: Tools (vertical sub-tabs) -->
						<section class="speedex-panel" data-tab="tools" role="tabpanel" hidden>
							<div class="speedex-card">
								<div class="speedex-subtabs-layout">
									<div class="speedex-subtabs-nav" role="tablist">
										<button type="button" class="speedex-subtab-btn is-active" role="tab" data-subtab="tools-purge" aria-selected="true">
											<?php echo $this->get_icon( 'clean' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Selective Purge', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="tools-transfer" aria-selected="false">
											<?php echo $this->get_icon( 'backup' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Import / Export', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="tools-migrate" aria-selected="false">
											<?php echo $this->get_icon( 'convert' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Migrate', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="tools-presets" aria-selected="false">
											<?php echo $this->get_icon( 'priority' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Presets & Nginx', 'speedex' ); ?></span>
										</button>
										<button type="button" class="speedex-subtab-btn" role="tab" data-subtab="tools-debug" aria-selected="false">
											<?php echo $this->get_icon( 'tools' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
											<span><?php esc_html_e( 'Troubleshooting', 'speedex' ); ?></span>
										</button>
									</div>
									<div>
										<!-- Sub-tab: Selective Purge -->
										<div class="speedex-subpanel is-active" data-subtab="tools-purge">
											<h2><?php esc_html_e( 'Selective Cache Purge', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Clear specific cached pages, error pages, assets, or opcode cache individually.', 'speedex' ); ?></p>
											<div class="speedex-cleanup-grid">
												<?php
												$purge_items = array(
													'home'   => array( __( 'Purge Homepage', 'speedex' ), __( 'Only clear the front page cache.', 'speedex' ) ),
													'pages'  => array( __( 'Purge Pages', 'speedex' ), __( 'Clear cached HTML pages.', 'speedex' ) ),
													'403'    => array( __( 'Purge 403 Errors', 'speedex' ), __( 'Clear cached 403 error responses.', 'speedex' ) ),
													'404'    => array( __( 'Purge 404 Errors', 'speedex' ), __( 'Clear cached 404 error responses.', 'speedex' ) ),
													'500'    => array( __( 'Purge 500 Errors', 'speedex' ), __( 'Clear cached 500 error responses.', 'speedex' ) ),
													'assets' => array( __( 'Purge CSS / JS Cache', 'speedex' ), __( 'Clear minified and combined assets.', 'speedex' ) ),
													'opcode' => array( __( 'Purge Opcode Cache', 'speedex' ), __( 'Reset PHP OPcache entries.', 'speedex' ) ),
													'all'    => array( __( 'Purge Everything', 'speedex' ), __( 'Clear all Speedex cached files.', 'speedex' ) ),
												);
												foreach ( $purge_items as $p_scope => $p_meta ) :
													$sp_url = wp_nonce_url(
														admin_url( 'admin-post.php?action=speedex_selective_purge&scope=' . rawurlencode( $p_scope ) ),
														self::SELECTIVE_PURGE_NONCE_ACTION
													);
													?>
													<a class="speedex-cleanup-card" href="<?php echo esc_url( $sp_url ); ?>">
														<span>
															<span class="speedex-cleanup-title"><?php echo esc_html( $p_meta[0] ); ?></span>
															<span class="speedex-cleanup-desc"><?php echo esc_html( $p_meta[1] ); ?></span>
														</span>
														<?php if ( in_array( $p_scope, array( 'all', 'pages' ), true ) ) : ?>
															<span id="speedex-purge-stat-<?php echo esc_attr( $p_scope ); ?>" class="speedex-count-pill<?php echo (int) $cache['files'] > 0 ? ' has-items' : ''; ?>"><?php echo esc_html( number_format_i18n( (int) $cache['files'] ) ); ?></span>
														<?php endif; ?>
													</a>
												<?php endforeach; ?>
											</div>

											<hr style="margin: 18px 0; border: 0; border-top: 1px solid var(--sx-border);">
											<h3><?php esc_html_e( 'Purge By...', 'speedex' ); ?></h3>
											<p class="speedex-card-desc"><?php esc_html_e( 'Enter one URL, tag slug, post ID, or category slug per line.', 'speedex' ); ?></p>
											<div class="speedex-segmented" role="group" data-target-input="speedex-purge-by-type" style="margin-bottom: 10px;">
												<input id="speedex-purge-by-type" type="hidden" name="purge_by_type" value="url" form="speedex-purge-list-form">
												<button type="button" class="speedex-seg-btn is-active" data-value="url" aria-pressed="true"><?php esc_html_e( 'URL', 'speedex' ); ?></button>
												<button type="button" class="speedex-seg-btn" data-value="tag" aria-pressed="false"><?php esc_html_e( 'Tag', 'speedex' ); ?></button>
												<button type="button" class="speedex-seg-btn" data-value="id" aria-pressed="false"><?php esc_html_e( 'Post ID', 'speedex' ); ?></button>
												<button type="button" class="speedex-seg-btn" data-value="category" aria-pressed="false"><?php esc_html_e( 'Category', 'speedex' ); ?></button>
											</div>
											<textarea id="speedex-purge-items" form="speedex-purge-list-form" name="purge_items" class="speedex-textarea" placeholder="https://example.com/sample-page/&#10;https://example.com/sample-page/*"></textarea>
											<p style="margin-top: 10px;">
												<button id="speedex-purge-list-btn" type="button" class="speedex-btn speedex-btn-primary">
													<?php esc_html_e( 'Purge List', 'speedex' ); ?>
												</button>
											</p>
										</div>

										<!-- Sub-tab: Import / Export -->
										<div class="speedex-subpanel" data-subtab="tools-transfer" hidden>
											<?php
											$export_json = ( new PresetsAndTransfer() )->export_json( $this->settings );
											$export_url  = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_export_json' ), self::IMPORT_NONCE_ACTION );
											?>
											<h2><?php esc_html_e( 'Export Settings', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Download or copy your Speedex JSON configuration to transfer it to another site.', 'speedex' ); ?></p>
											<div class="speedex-card-actions" style="margin-bottom: 10px;">
												<a class="speedex-btn speedex-btn-primary" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Download JSON File', 'speedex' ); ?></a>
												<button id="speedex-copy-json-btn" type="button" class="speedex-btn"><?php esc_html_e( 'Copy JSON', 'speedex' ); ?></button>
											</div>
											<textarea id="speedex-export-json" class="speedex-code" readonly aria-label="<?php esc_attr_e( 'Export Settings (JSON)', 'speedex' ); ?>"><?php echo esc_textarea( $export_json ); ?></textarea>

											<h2 style="margin-top: 18px;"><?php esc_html_e( 'Import Settings', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Paste a previously exported Speedex JSON payload below to replace current settings.', 'speedex' ); ?></p>
											<textarea form="speedex-import-json-form" name="import_json" class="speedex-textarea" placeholder='{ "plugin": "speedex", "settings": { ... } }'></textarea>
											<p style="margin-top: 10px;">
												<button type="submit" form="speedex-import-json-form" class="speedex-btn speedex-btn-primary">
													<?php esc_html_e( 'Import Settings', 'speedex' ); ?>
												</button>
											</p>
										</div>

										<!-- Sub-tab: Migrate from other plugins -->
										<div class="speedex-subpanel" data-subtab="tools-migrate" hidden>
											<h2><?php esc_html_e( 'Migrate Settings', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Import compatible caching, optimization, and tweak settings stored by another plugin.', 'speedex' ); ?></p>
											<div class="speedex-cleanup-grid">
												<?php
												$migrators = array(
													'wp_rocket'   => array( 'WP Rocket', __( 'Mobile, exclusions, preload, CSS/JS, lazy load, and emojis.', 'speedex' ) ),
													'perfmatters' => array( 'Perfmatters', __( 'WordPress cleanup, lazy load, defer, and delay JS.', 'speedex' ) ),
													'litespeed'   => array( 'LiteSpeed Cache', __( 'Page cache, minify/combine, browser cache, and exclusions.', 'speedex' ) ),
													'speedino'    => array( 'Speedino', __( 'Import matching Speedex-compatible options.', 'speedex' ) ),
												);
												foreach ( $migrators as $m_key => $m_meta ) :
													$m_url = wp_nonce_url(
														admin_url( 'admin-post.php?action=speedex_migrate_plugin&source=' . rawurlencode( $m_key ) ),
														self::IMPORT_NONCE_ACTION
													);
													?>
													<a class="speedex-cleanup-card" href="<?php echo esc_url( $m_url ); ?>">
														<span>
															<span class="speedex-cleanup-title">
																<?php
																echo esc_html(
																	sprintf(
																		/* translators: %s: source plugin name. */
																		__( 'Migrate from %s', 'speedex' ),
																		$m_meta[0]
																	)
																);
																?>
															</span>
															<span class="speedex-cleanup-desc"><?php echo esc_html( $m_meta[1] ); ?></span>
														</span>
													</a>
												<?php endforeach; ?>
											</div>
										</div>

										<!-- Sub-tab: Presets & Nginx -->
										<div class="speedex-subpanel" data-subtab="tools-presets" hidden>
											<h2><?php esc_html_e( 'One-Click Presets', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Apply a recommended optimization profile with one click.', 'speedex' ); ?></p>
											<div class="speedex-card-actions" style="margin-bottom: 18px;">
												<?php
												$recommended_url = wp_nonce_url(
													admin_url( 'admin-post.php?action=speedex_apply_recommended_profile' ),
													self::PRESET_NONCE_ACTION
												);
												?>
												<a class="speedex-btn speedex-btn-primary" href="<?php echo esc_url( $recommended_url ); ?>"><?php esc_html_e( 'Recommended for Your Site', 'speedex' ); ?></a>
												<?php
												$preset_labels = array(
													'safe'       => __( 'Safe Preset', 'speedex' ),
													'balanced'   => __( 'Balanced Preset', 'speedex' ),
													'aggressive' => __( 'Aggressive Preset', 'speedex' ),
												);
												foreach ( $preset_labels as $preset_key => $preset_text ) :
													$preset_url = wp_nonce_url(
														admin_url( 'admin-post.php?action=speedex_apply_preset&preset=' . rawurlencode( $preset_key ) ),
														self::PRESET_NONCE_ACTION
													);
													?>
													<a class="speedex-btn" href="<?php echo esc_url( $preset_url ); ?>"><?php echo esc_html( $preset_text ); ?></a>
												<?php endforeach; ?>
											</div>

											<h2><?php esc_html_e( 'Nginx Configuration', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Copy these rules into your Nginx server block if you run Nginx.', 'speedex' ); ?></p>
											<?php
											$nginx_rules = ( new NginxConfig() )->generate(
												array(
													'compression'   => ! empty( $values['compression'] ),
													'browser_cache' => ! empty( $values['browser_cache'] ),
													'page_cache'    => ! empty( $values['page_cache'] ),
												)
											);
											?>
											<textarea class="speedex-code" readonly aria-label="<?php esc_attr_e( 'Nginx Configuration', 'speedex' ); ?>"><?php echo esc_textarea( $nginx_rules ); ?></textarea>
										</div>

										<!-- Sub-tab: Troubleshooting -->
										<div class="speedex-subpanel" data-subtab="tools-debug" hidden>
											<h2><?php esc_html_e( 'Troubleshooting', 'speedex' ); ?></h2>
											<p class="speedex-card-desc"><?php esc_html_e( 'Use these safe checks when a page does not render as expected.', 'speedex' ); ?></p>
											<p class="speedex-card-desc">
												<?php esc_html_e( 'To view any page without Speedex optimizations, append the query parameter below to its URL:', 'speedex' ); ?>
												<code class="speedex-inline-code">?nospeedex=1</code>
											</p>
											<p class="speedex-card-desc">
												<?php esc_html_e( 'To temporarily disable all Speedex optimizations site-wide, add this line to wp-config.php:', 'speedex' ); ?>
												<code class="speedex-inline-code">define( 'SPEEDEX_DISABLE', true );</code>
											</p>

											<hr style="margin: 22px 0; border: 0; border-top: 1px solid var(--sx-border);">
											<h3><?php esc_html_e( 'Reset All Settings', 'speedex' ); ?></h3>
											<div class="speedex-warning-box">
												<?php esc_html_e( 'This restores all Speedex settings to their initial defaults, clears the preload queue, and purges all cached pages.', 'speedex' ); ?>
											</div>
											<label class="speedex-confirm-label">
												<input form="speedex-reset-settings-form" type="checkbox" name="reset_confirmed" value="1" class="speedex-backup-confirm-check" data-controls-btn="speedex-reset-btn">
												<span><?php esc_html_e( 'I understand this will reset all Speedex settings to defaults.', 'speedex' ); ?></span>
											</label>
											<button id="speedex-reset-btn" type="submit" form="speedex-reset-settings-form" class="speedex-btn" disabled>
												<?php echo $this->get_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
												<span><?php esc_html_e( 'Reset All Settings', 'speedex' ); ?></span>
											</button>
										</div>
									</div>
								</div>
							</div>
						</section>
					</main>

					<!-- Sticky Side Stats Card -->
					<aside class="speedex-sidebar" aria-label="<?php esc_attr_e( 'Speedex Status', 'speedex' ); ?>">
						<div class="speedex-ring-wrap">
							<svg class="speedex-ring-svg" viewBox="0 0 120 120" aria-hidden="true">
								<circle class="speedex-ring-bg" cx="60" cy="60" r="54"></circle>
								<circle
									id="speedex-ring-fg"
									class="speedex-ring-fg<?php echo esc_attr( $state_mod ); ?>"
									cx="60"
									cy="60"
									r="54"
									stroke-dasharray="<?php echo esc_attr( number_format( $circumference, 2, '.', '' ) ); ?>"
									stroke-dashoffset="<?php echo esc_attr( number_format( $dash_offset, 2, '.', '' ) ); ?>"
								></circle>
							</svg>
							<div class="speedex-ring-center">
								<span id="speedex-ring-count" class="speedex-ring-count" dir="ltr"><?php echo esc_html( $active_count . ' / ' . $total_count ); ?></span>
								<span class="speedex-ring-sub"><?php esc_html_e( 'Active optimizations', 'speedex' ); ?></span>
							</div>
						</div>

						<div id="speedex-sidebar-status" class="speedex-sidebar-status<?php echo esc_attr( $state_mod ); ?>">
							<?php echo $this->get_icon( 'shield' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
							<span id="speedex-status-label"><?php echo esc_html( $status ); ?></span>
						</div>

						<ul class="speedex-sidebar-checks">
							<li>
								<span id="speedex-dot-page-cache" class="speedex-dot-check<?php echo ! empty( $values['page_cache'] ) ? '' : ' is-off'; ?>"><?php echo $this->get_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
								<span id="speedex-label-page-cache" data-on-text="<?php esc_attr_e( 'Page cache is active', 'speedex' ); ?>" data-off-text="<?php esc_attr_e( 'Page cache is disabled', 'speedex' ); ?>"><?php echo ! empty( $values['page_cache'] ) ? esc_html__( 'Page cache is active', 'speedex' ) : esc_html__( 'Page cache is disabled', 'speedex' ); ?></span>
							</li>
							<li>
								<span class="speedex-dot-check<?php echo ! empty( $values['compression'] ) ? '' : ' is-off'; ?>"><?php echo $this->get_icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
								<span><?php echo esc_html( $env['server_label'] ); ?></span>
							</li>
							<li>
								<span class="speedex-dot-check<?php echo empty( $conflicts ) ? '' : ' is-warn'; ?>"><?php echo empty( $conflicts ) ? $this->get_icon( 'check' ) : $this->get_icon( 'warn' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?></span>
								<span><?php echo empty( $conflicts ) ? esc_html__( 'No plugin conflicts', 'speedex' ) : esc_html__( 'Caching plugin conflict detected', 'speedex' ); ?></span>
							</li>
						</ul>

						<div class="speedex-sidebar-meta">
							<span><?php esc_html_e( 'Speedex version', 'speedex' ); ?></span>
							<strong>v<?php echo esc_html( SPEEDEX_VERSION ); ?></strong>
						</div>

						<div class="speedex-sidebar-actions-row">
							<a id="speedex-preload-btn" class="speedex-btn" href="<?php echo esc_url( $preload_url ); ?>">
								<?php echo $this->get_icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
								<span><?php esc_html_e( 'Preload Now', 'speedex' ); ?></span>
							</a>
							<a id="speedex-purge-btn" class="speedex-btn" href="<?php echo esc_url( $purge_url ); ?>">
								<?php echo $this->get_icon( 'clean' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
								<span><?php esc_html_e( 'Purge Cache', 'speedex' ); ?></span>
							</a>
						</div>

						<button id="speedex-save-btn" type="submit" class="speedex-btn speedex-btn-primary speedex-btn-full">
							<?php echo $this->get_icon( 'save' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG icon. ?>
							<span><?php esc_html_e( 'Save Settings', 'speedex' ); ?></span>
						</button>
						<div id="speedex-save-status" class="speedex-save-status" role="status" aria-live="polite"></div>
					</aside>
				</div>
			</form>

			<!-- Detached auxiliary POST forms (valid HTML, no nested forms) -->
			<form id="speedex-purge-list-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<?php wp_nonce_field( self::SELECTIVE_PURGE_NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="speedex_selective_purge">
				<input type="hidden" name="scope" value="list">
			</form>
			<form id="speedex-import-json-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<?php wp_nonce_field( self::IMPORT_NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="speedex_import_json">
			</form>
			<form id="speedex-reset-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<?php wp_nonce_field( self::IMPORT_NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="speedex_reset_settings">
			</form>
			<form id="speedex-db-innodb-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<?php wp_nonce_field( self::DB_INNODB_NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="speedex_db_innodb">
			</form>
			<form id="speedex-db-orphans-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
				<?php wp_nonce_field( self::DB_INNODB_NONCE_ACTION ); ?>
				<input type="hidden" name="action" value="speedex_db_orphans">
			</form>
		</div>
		<?php
	}

	/**
	 * Render a modern pill toggle switch field.
	 *
	 * @param string               $key         Setting key.
	 * @param string               $label       Field label.
	 * @param string               $description Short description.
	 * @param array<string, mixed> $values      Current settings map.
	 * @return void
	 */
	private function render_toggle( $key, $label, $description, array $values ) {
		$id      = 'speedex-field-' . $key;
		$checked = ! empty( $values[ $key ] );
		?>
		<div class="speedex-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label">
				<?php echo esc_html( $label ); ?>
				<span class="speedex-field-desc"><?php echo esc_html( $description ); ?></span>
			</label>
			<label class="speedex-switch" for="<?php echo esc_attr( $id ); ?>">
				<input type="hidden" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="0">
				<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>>
				<span class="speedex-switch-track" aria-hidden="true"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * Render a select dropdown field.
	 *
	 * @param string                $key     Setting key.
	 * @param string                $label   Field label.
	 * @param array<string, string> $choices Option value => label map.
	 * @param array<string, mixed>  $values  Current settings map.
	 * @return void
	 */
	private function render_select( $key, $label, array $choices, array $values ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
		?>
		<div class="speedex-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label"><?php echo esc_html( $label ); ?></label>
			<select id="<?php echo esc_attr( $id ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]">
				<?php foreach ( $choices as $val => $text ) : ?>
					<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current, (string) $val ); ?>>
						<?php echo esc_html( $text ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Render a numeric input field.
	 *
	 * @param string               $key    Setting key.
	 * @param string               $label  Field label.
	 * @param int                  $min    Minimum allowed value.
	 * @param int                  $max    Maximum allowed value.
	 * @param array<string, mixed> $values Current settings map.
	 * @return void
	 */
	private function render_number( $key, $label, $min, $max, array $values, $show_when = '' ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (int) $values[ $key ] : $min;
		$attr    = '' !== $show_when ? ' data-show-when="' . esc_attr( $show_when ) . '"' : '';
		?>
		<div class="speedex-field"<?php echo $attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute string. ?>>
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="number" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $current ); ?>">
		</div>
		<?php
	}

	/**
	 * Render a horizontal segmented button group backed by a hidden input field.
	 *
	 * @param string                $key         Setting key.
	 * @param string                $label       Field label.
	 * @param string                $description Short description.
	 * @param array<string, string> $choices     Option value => label map.
	 * @param array<string, mixed>  $values      Current settings map.
	 * @param string                $show_when   Optional parent toggle key for conditional visibility.
	 * @return void
	 */
	private function render_segmented( $key, $label, $description, array $choices, array $values, $show_when = '' ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
		$attr    = '' !== $show_when ? ' data-show-when="' . esc_attr( $show_when ) . '"' : '';
		?>
		<div class="speedex-field"<?php echo $attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute string. ?>>
			<span class="speedex-field-label">
				<?php echo esc_html( $label ); ?>
				<?php if ( '' !== $description ) : ?>
					<span class="speedex-field-desc"><?php echo esc_html( $description ); ?></span>
				<?php endif; ?>
			</span>
			<div class="speedex-segmented" role="group" aria-label="<?php echo esc_attr( $label ); ?>" data-target-input="<?php echo esc_attr( $id ); ?>">
				<input id="<?php echo esc_attr( $id ); ?>" type="hidden" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $current ); ?>">
				<?php foreach ( $choices as $val => $text ) : ?>
					<?php $is_active = ( $current === (string) $val ); ?>
					<button
						type="button"
						class="speedex-seg-btn<?php echo $is_active ? ' is-active' : ''; ?>"
						data-value="<?php echo esc_attr( $val ); ?>"
						aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>"
					>
						<?php echo esc_html( $text ); ?>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render a multi-line textarea field (array values joined by newlines).
	 *
	 * @param string               $key         Setting key.
	 * @param string               $label       Field label.
	 * @param string               $description Short description.
	 * @param string               $placeholder Placeholder text.
	 * @param array<string, mixed> $values      Current settings map.
	 * @param string               $show_when   Optional parent toggle key for conditional visibility.
	 * @return void
	 */
	private function render_textarea( $key, $label, $description, $placeholder, array $values, $show_when = '' ) {
		$id      = 'speedex-field-' . $key;
		$raw     = isset( $values[ $key ] ) ? $values[ $key ] : '';
		$current = is_array( $raw ) ? implode( "\n", $raw ) : (string) $raw;
		$attr    = '' !== $show_when ? ' data-show-when="' . esc_attr( $show_when ) . '"' : '';
		?>
		<div class="speedex-field speedex-field-stacked"<?php echo $attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute string. ?>>
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label">
				<?php echo esc_html( $label ); ?>
				<?php if ( '' !== $description ) : ?>
					<span class="speedex-field-desc"><?php echo esc_html( $description ); ?></span>
				<?php endif; ?>
			</label>
			<textarea id="<?php echo esc_attr( $id ); ?>" class="speedex-textarea" placeholder="<?php echo esc_attr( $placeholder ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $current ); ?></textarea>
		</div>
		<?php
	}

	/**
	 * Render a text input field.
	 *
	 * @param string               $key         Setting key.
	 * @param string               $label       Field label.
	 * @param string               $placeholder Placeholder text.
	 * @param array<string, mixed> $values      Current settings map.
	 * @param string               $show_when   Optional parent toggle key for conditional visibility.
	 * @return void
	 */
	private function render_text( $key, $label, $placeholder, array $values, $show_when = '' ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
		$attr    = '' !== $show_when ? ' data-show-when="' . esc_attr( $show_when ) . '"' : '';
		?>
		<div class="speedex-field"<?php echo $attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute string. ?>>
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="url" class="regular-text" placeholder="<?php echo esc_attr( $placeholder ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $current ); ?>">
		</div>
		<?php
	}
}
