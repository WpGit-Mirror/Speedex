<?php
/**
 * WordPress admin dashboard page, menus, AJAX save handler, and sticky summary UI.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

use Speedex\Plugin;
use Speedex\Server\NginxConfig;
use Speedex\Settings;
use Speedex\Tools\DatabaseBackup;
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
	 * Nonce action for database backup export.
	 */
	const BACKUP_NONCE_ACTION = 'speedex_db_backup';

	/**
	 * Nonce action for applying a one-click optimization preset.
	 */
	const PRESET_NONCE_ACTION = 'speedex_apply_preset';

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
		add_action( 'admin_post_speedex_purge_cache', array( $this, 'handle_purge_cache' ) );
		add_action( 'admin_post_speedex_db_backup', array( $this, 'handle_db_backup' ) );
		add_action( 'admin_post_speedex_apply_preset', array( $this, 'handle_apply_preset' ) );
	}

	/**
	 * Return the ordered list of horizontal main navigation tabs.
	 *
	 * @return array<string, string>
	 */
	public function get_tabs() {
		return array(
			'overview' => __( 'Overview', 'speedex' ),
			'cache'    => __( 'Cache', 'speedex' ),
			'assets'   => __( 'Assets', 'speedex' ),
			'media'    => __( 'Media', 'speedex' ),
			'priority' => __( 'Priority', 'speedex' ),
			'database' => __( 'Database', 'speedex' ),
			'tweaks'   => __( 'Tweaks', 'speedex' ),
			'tools'    => __( 'Tools', 'speedex' ),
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
			'dashicons-performance',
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

		wp_enqueue_style(
			'speedex-admin',
			SPEEDEX_URL . 'assets/css/admin.css',
			array(),
			SPEEDEX_VERSION
		);

		wp_enqueue_script(
			'speedex-admin',
			SPEEDEX_URL . 'assets/js/admin.js',
			array(),
			SPEEDEX_VERSION,
			true
		);

		wp_localize_script(
			'speedex-admin',
			'speedexAdmin',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( self::SAVE_NONCE_ACTION ),
				'savingText' => __( 'Saving...', 'speedex' ),
				'savedText'  => __( 'Settings saved.', 'speedex' ),
				'errorText'  => __( 'Could not save settings.', 'speedex' ),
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

		wp_send_json_success(
			array(
				'message'     => __( 'Settings saved.', 'speedex' ),
				'score'       => $score,
				'statusLabel' => $this->get_status_label( $score ),
			)
		);
	}

	/**
	 * Handle cache purge action from admin bar or submenu.
	 *
	 * @return void
	 */
	public function handle_purge_cache() {
		check_admin_referer( self::PURGE_NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'speedex' ) );
		}

		Plugin::instance()->page_cache()->purge_all();

		$redirect = add_query_arg(
			array(
				'page'          => self::MENU_SLUG,
				'speedex_purged' => '1',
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

		$values = $this->settings->all();
		$score  = $this->calculate_score( $values );
		$status = $this->get_status_label( $score );
		$tabs   = $this->get_tabs();
		$env    = Plugin::instance()->server()->get_environment_info();
		$oc     = ( new ObjectCacheStatus( Plugin::instance()->server() ) )->get_report();

		$score_class = 'speedex-score-badge';
		if ( $score < 40 ) {
			$score_class .= ' is-low';
		} elseif ( $score < 75 ) {
			$score_class .= ' is-medium';
		}

		$purge_url  = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_purge_cache' ), self::PURGE_NONCE_ACTION );
		$backup_url = wp_nonce_url( admin_url( 'admin-post.php?action=speedex_db_backup' ), self::BACKUP_NONCE_ACTION );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
		$purged = isset( $_GET['speedex_purged'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['speedex_purged'] ) );
		?>
		<div class="wrap speedex-wrap">
			<?php if ( $purged ) : ?>
				<div class="notice notice-success is-dismissible" role="status">
					<p><?php esc_html_e( 'Speedex page cache purged.', 'speedex' ); ?></p>
				</div>
			<?php endif; ?>

			<form id="speedex-settings-form" method="post" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
				<!-- Sticky summary box: score, status, version, Save button -->
				<div class="speedex-sticky-bar" role="region" aria-label="<?php esc_attr_e( 'Speedex Status', 'speedex' ); ?>">
					<div class="speedex-brand">
						<h1><?php esc_html_e( 'Speedex', 'speedex' ); ?></h1>
						<span class="speedex-version">v<?php echo esc_html( SPEEDEX_VERSION ); ?></span>
					</div>
					<div class="speedex-summary-stats">
						<span id="speedex-score-badge" class="<?php echo esc_attr( $score_class ); ?>">
							<span><?php esc_html_e( 'Score', 'speedex' ); ?>:</span>
							<span data-score-value><?php echo esc_html( $score . '/100' ); ?></span>
						</span>
						<span id="speedex-status-pill" class="speedex-status-pill"><?php echo esc_html( $status ); ?></span>
						<span id="speedex-save-status" class="speedex-save-status" role="status" aria-live="polite"></span>
						<a class="button" href="<?php echo esc_url( $purge_url ); ?>"><?php esc_html_e( 'Purge Cache', 'speedex' ); ?></a>
						<button id="speedex-save-btn" type="submit" class="button button-primary">
							<?php esc_html_e( 'Save Settings', 'speedex' ); ?>
						</button>
					</div>
				</div>

				<!-- Horizontal main navigation tabs -->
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
							<?php echo esc_html( $tab_label ); ?>
						</button>
						<?php
						$first = false;
					endforeach;
					?>
				</nav>

				<!-- Tab: Overview -->
				<section class="speedex-panel is-active" data-tab="overview" role="tabpanel">
					<div class="speedex-grid">
						<div class="speedex-card">
							<h3><?php esc_html_e( 'Web Server', 'speedex' ); ?></h3>
							<p><?php echo esc_html( $env['server_label'] ); ?></p>
						</div>
						<div class="speedex-card">
							<h3><?php esc_html_e( 'PHP Version', 'speedex' ); ?></h3>
							<p><?php echo esc_html( $env['php_version'] ); ?></p>
						</div>
						<div class="speedex-card">
							<h3><?php esc_html_e( 'Object Cache', 'speedex' ); ?></h3>
							<p><?php echo esc_html( $oc['status_label'] ); ?></p>
						</div>
					</div>
				</section>

				<!-- Tab: Cache -->
				<section class="speedex-panel" data-tab="cache" role="tabpanel" hidden>
					<?php
					$this->render_toggle( 'page_cache', __( 'Enable Page Cache', 'speedex' ), __( 'Serve cached HTML pages for faster TTFB.', 'speedex' ), $values );
					$this->render_select(
						'server_mode',
						__( 'Web Server Mode', 'speedex' ),
						array(
							'auto'      => __( 'Auto-detect', 'speedex' ),
							'litespeed' => __( 'LiteSpeed / OpenLiteSpeed', 'speedex' ),
							'apache'    => __( 'Apache', 'speedex' ),
							'nginx'     => __( 'Nginx', 'speedex' ),
							'php'       => __( 'PHP Drop-in', 'speedex' ),
						),
						$values
					);
					$this->render_toggle( 'browser_cache', __( 'Browser Cache', 'speedex' ), __( 'Add long-lived cache headers for static assets.', 'speedex' ), $values );
					$this->render_toggle( 'compression', __( 'Gzip / Brotli Compression', 'speedex' ), __( 'Compress HTML, CSS, and JS responses.', 'speedex' ), $values );
					$this->render_toggle( 'cache_mobile', __( 'Separate Mobile Cache', 'speedex' ), __( 'Store separate cache files for mobile visitors.', 'speedex' ), $values );
					$this->render_toggle( 'cache_preload', __( 'Cache Preload', 'speedex' ), __( 'Warm public pages in bounded batches.', 'speedex' ), $values );
					$this->render_number( 'cache_lifespan', __( 'Cache Lifespan (hours)', 'speedex' ), 1, 720, $values );
					?>
				</section>

				<!-- Tab: Assets -->
				<section class="speedex-panel" data-tab="assets" role="tabpanel" hidden>
					<?php
					$this->render_toggle( 'minify_html', __( 'Minify HTML', 'speedex' ), __( 'Strip redundant whitespace while preserving code and pre blocks.', 'speedex' ), $values );
					$this->render_toggle( 'minify_css', __( 'Minify CSS', 'speedex' ), __( 'Compress CSS files safely.', 'speedex' ), $values );
					$this->render_toggle( 'combine_css', __( 'Combine CSS', 'speedex' ), __( 'Reduce CSS HTTP requests.', 'speedex' ), $values );
					$this->render_toggle( 'rucss', __( 'Remove Unused CSS (RUCSS)', 'speedex' ), __( 'Prune or defer unused CSS rules.', 'speedex' ), $values );
					$this->render_select(
						'rucss_behavior',
						__( 'Unused CSS Behavior', 'speedex' ),
						array(
							'delay'  => __( 'Delay', 'speedex' ),
							'async'  => __( 'Async', 'speedex' ),
							'remove' => __( 'Remove', 'speedex' ),
						),
						$values
					);
					$this->render_toggle( 'minify_js', __( 'Minify JavaScript', 'speedex' ), __( 'Conservatively compress JS without breaking syntax.', 'speedex' ), $values );
					$this->render_toggle( 'combine_js', __( 'Combine JavaScript', 'speedex' ), __( 'Merge eligible JS scripts safely.', 'speedex' ), $values );
					$this->render_toggle( 'defer_js', __( 'Defer JavaScript', 'speedex' ), __( 'Prevent render-blocking scripts.', 'speedex' ), $values );
					$this->render_toggle( 'delay_js', __( 'Delay JavaScript Until Interaction', 'speedex' ), __( 'Improve INP and Total Blocking Time.', 'speedex' ), $values );
					?>
				</section>

				<!-- Tab: Media (vertical sub-tabs) -->
				<section class="speedex-panel" data-tab="media" role="tabpanel" hidden>
					<div class="speedex-subtabs-layout">
						<div class="speedex-subtabs-nav" role="tablist">
							<button type="button" class="speedex-subtab-btn is-active" data-subtab="media-lazy" aria-selected="true"><?php esc_html_e( 'Lazy Load', 'speedex' ); ?></button>
							<button type="button" class="speedex-subtab-btn" data-subtab="media-cdn" aria-selected="false"><?php esc_html_e( 'Modern Images & CDN', 'speedex' ); ?></button>
							<button type="button" class="speedex-subtab-btn" data-subtab="media-convert" aria-selected="false"><?php esc_html_e( 'WebP / AVIF Converter', 'speedex' ); ?></button>
						</div>
						<div>
							<div class="speedex-subpanel is-active" data-subtab="media-lazy">
								<?php
								$this->render_toggle( 'lazy_load_images', __( 'Lazy Load Images', 'speedex' ), __( 'Defer offscreen images using IntersectionObserver.', 'speedex' ), $values );
								$this->render_toggle( 'lazy_load_iframes', __( 'Lazy Load Iframes', 'speedex' ), __( 'Defer offscreen embeds and maps.', 'speedex' ), $values );
								$this->render_toggle( 'lazy_load_backgrounds', __( 'Lazy Load CSS Backgrounds', 'speedex' ), __( 'Defer inline background-image URLs.', 'speedex' ), $values );
								$this->render_toggle( 'youtube_facade', __( 'YouTube Facade', 'speedex' ), __( 'Replace heavy YouTube iframes with a click-to-play preview.', 'speedex' ), $values );
								$this->render_number( 'lazy_load_exclude_first', __( 'Exclude First N Images', 'speedex' ), 0, 20, $values );
								?>
							</div>
							<div class="speedex-subpanel" data-subtab="media-cdn" hidden>
								<?php
								$this->render_toggle( 'serve_webp_avif', __( 'Serve WebP / AVIF Siblings', 'speedex' ), __( 'Automatically serve smaller sibling files when accepted by the browser.', 'speedex' ), $values );
								$this->render_toggle( 'cdn_enabled', __( 'Enable CDN Rewriting', 'speedex' ), __( 'Rewrite static asset URLs to your pull-zone CDN domain.', 'speedex' ), $values );
								$this->render_text( 'cdn_url', __( 'CDN URL', 'speedex' ), 'https://cdn.example.com', $values );
								?>
							</div>
							<div class="speedex-subpanel" data-subtab="media-convert" hidden>
								<?php
								$this->render_toggle( 'image_convert_auto', __( 'Auto-Convert on Upload', 'speedex' ), __( 'Convert new JPG/JPEG/PNG uploads while keeping originals intact.', 'speedex' ), $values );
								$this->render_select(
									'image_convert_format',
									__( 'Target Format', 'speedex' ),
									array(
										'webp' => 'WebP',
										'avif' => 'AVIF',
									),
									$values
								);
								$this->render_number( 'image_convert_quality', __( 'Conversion Quality', 'speedex' ), 60, 100, $values );
								$this->render_toggle( 'image_convert_skip_larger', __( 'Skip Larger Outputs', 'speedex' ), __( 'Automatically discard converted files larger than the original.', 'speedex' ), $values );
								?>
							</div>
						</div>
					</div>
				</section>

				<!-- Tab: Priority -->
				<section class="speedex-panel" data-tab="priority" role="tabpanel" hidden>
					<?php
					$this->render_toggle( 'perf_hints', __( 'Performance Hints (LCP)', 'speedex' ), __( 'Discover and preload above-the-fold LCP images.', 'speedex' ), $values );
					$this->render_toggle( 'product_gallery_lcp', __( 'WooCommerce Gallery LCP Boost', 'speedex' ), __( 'Set fetchpriority="high" on the first product gallery image.', 'speedex' ), $values );
					$this->render_toggle( 'add_missing_dimensions', __( 'Add Missing Dimensions (CLS)', 'speedex' ), __( 'Inject width and height on local images lacking explicit dimensions.', 'speedex' ), $values );
					$this->render_toggle( 'font_display_swap', __( 'Font Display Swap', 'speedex' ), __( 'Add font-display: swap to @font-face declarations.', 'speedex' ), $values );
					$this->render_toggle( 'disable_google_fonts', __( 'Disable Google Fonts', 'speedex' ), __( 'Remove external Google Fonts links.', 'speedex' ), $values );
					?>
				</section>

				<!-- Tab: Database (vertical sub-tabs) -->
				<section class="speedex-panel" data-tab="database" role="tabpanel" hidden>
					<div class="speedex-subtabs-layout">
						<div class="speedex-subtabs-nav" role="tablist">
							<button type="button" class="speedex-subtab-btn is-active" data-subtab="db-clean" aria-selected="true"><?php esc_html_e( 'Cleanup', 'speedex' ); ?></button>
							<button type="button" class="speedex-subtab-btn" data-subtab="db-innodb" aria-selected="false"><?php esc_html_e( 'InnoDB Converter', 'speedex' ); ?></button>
							<button type="button" class="speedex-subtab-btn" data-subtab="db-orphans" aria-selected="false"><?php esc_html_e( 'Orphan Tables', 'speedex' ); ?></button>
							<button type="button" class="speedex-subtab-btn" data-subtab="db-backup" aria-selected="false"><?php esc_html_e( 'Backup & Restore', 'speedex' ); ?></button>
						</div>
						<div>
							<div class="speedex-subpanel is-active" data-subtab="db-clean">
								<?php
								$this->render_toggle( 'db_clean_revisions', __( 'Clean Post Revisions', 'speedex' ), __( 'Remove old post revisions.', 'speedex' ), $values );
								$this->render_number( 'db_keep_revisions', __( 'Keep Latest Revisions', 'speedex' ), 0, 100, $values );
								$this->render_toggle( 'db_clean_auto_drafts', __( 'Clean Auto-Drafts', 'speedex' ), __( 'Remove unused auto-draft posts.', 'speedex' ), $values );
								$this->render_toggle( 'db_clean_trashed_posts', __( 'Clean Trashed Posts', 'speedex' ), __( 'Permanently delete trashed posts.', 'speedex' ), $values );
								$this->render_toggle( 'db_clean_spam_comments', __( 'Clean Spam Comments', 'speedex' ), __( 'Remove spam comments.', 'speedex' ), $values );
								$this->render_toggle( 'db_clean_trashed_comments', __( 'Clean Trashed Comments', 'speedex' ), __( 'Remove trashed comments.', 'speedex' ), $values );
								$this->render_toggle( 'db_clean_expired_transients', __( 'Clean Expired Transients', 'speedex' ), __( 'Remove expired transient options.', 'speedex' ), $values );
								$this->render_toggle( 'db_optimize_tables', __( 'Optimize Tables', 'speedex' ), __( 'Run OPTIMIZE TABLE during scheduled cleanup.', 'speedex' ), $values );
								?>
							</div>
							<div class="speedex-subpanel" data-subtab="db-innodb" hidden>
								<div class="speedex-warning-box">
									<?php esc_html_e( 'Converting MyISAM tables to InnoDB can improve concurrency on busy sites. Always download a SQL backup first.', 'speedex' ); ?>
								</div>
								<?php $this->render_toggle( 'db_innodb_enabled', __( 'Enable InnoDB Conversion Tool', 'speedex' ), __( 'Opt-in tool to convert MyISAM tables after backup confirmation.', 'speedex' ), $values ); ?>
								<label class="speedex-confirm-label">
									<input type="checkbox" class="speedex-backup-confirm-check" data-controls-btn="speedex-innodb-btn">
									<span><?php esc_html_e( 'I have taken a backup and I am sure I want to perform this action.', 'speedex' ); ?></span>
								</label>
								<button id="speedex-innodb-btn" type="button" class="button" disabled><?php esc_html_e( 'Convert Selected Tables to InnoDB', 'speedex' ); ?></button>
							</div>
							<div class="speedex-subpanel" data-subtab="db-orphans" hidden>
								<div class="speedex-warning-box">
									<?php esc_html_e( 'WordPress core tables and all installed plugins (active and inactive) are always protected. Always download a SQL backup before dropping tables.', 'speedex' ); ?>
								</div>
								<?php $this->render_toggle( 'db_orphan_scan_enabled', __( 'Enable Orphan Table Scanner', 'speedex' ), __( 'Scan tables left behind by deleted plugins.', 'speedex' ), $values ); ?>
								<label class="speedex-confirm-label">
									<input type="checkbox" class="speedex-backup-confirm-check" data-controls-btn="speedex-orphan-btn">
									<span><?php esc_html_e( 'I have taken a backup and I am sure I want to perform this action.', 'speedex' ); ?></span>
								</label>
								<button id="speedex-orphan-btn" type="button" class="button" disabled><?php esc_html_e( 'Delete Selected Orphan Tables', 'speedex' ); ?></button>
							</div>
							<div class="speedex-subpanel" data-subtab="db-backup" hidden>
								<p><?php esc_html_e( 'Download a phpMyAdmin-compatible .sql backup directly to your computer before making database changes.', 'speedex' ); ?></p>
								<p>
									<a class="button button-primary" href="<?php echo esc_url( $backup_url ); ?>">
										<?php esc_html_e( 'Download SQL Backup', 'speedex' ); ?>
									</a>
								</p>
							</div>
						</div>
					</div>
				</section>

				<!-- Tab: Tweaks -->
				<section class="speedex-panel" data-tab="tweaks" role="tabpanel" hidden>
					<?php
					$this->render_toggle( 'disable_emojis', __( 'Disable Emojis', 'speedex' ), __( 'Remove WordPress core emoji scripts and styles.', 'speedex' ), $values );
					$this->render_toggle( 'disable_embeds', __( 'Disable Embeds', 'speedex' ), __( 'Remove wp-embed and oEmbed discovery tags.', 'speedex' ), $values );
					$this->render_toggle( 'disable_xmlrpc', __( 'Disable XML-RPC', 'speedex' ), __( 'Block XML-RPC requests for better security and lower load.', 'speedex' ), $values );
					$this->render_toggle( 'disable_dashicons', __( 'Disable Dashicons for Guests', 'speedex' ), __( 'Unload Dashicons on the front-end for logged-out visitors.', 'speedex' ), $values );
					$this->render_toggle( 'remove_jquery_migrate', __( 'Remove jQuery Migrate', 'speedex' ), __( 'Remove jquery-migrate on the front-end only.', 'speedex' ), $values );
					$this->render_toggle( 'hide_wp_version', __( 'Hide WordPress Version', 'speedex' ), __( 'Remove the generator meta tag.', 'speedex' ), $values );
					$this->render_toggle( 'disable_self_pingbacks', __( 'Disable Self-Pingbacks', 'speedex' ), __( 'Stop internal pingbacks to your own site.', 'speedex' ), $values );
					$this->render_toggle( 'woo_disable_cart_fragments', __( 'Disable WooCommerce Cart Fragments', 'speedex' ), __( 'Unload wc-cart-fragments outside cart/checkout pages.', 'speedex' ), $values );
					?>
				</section>

				<!-- Tab: Tools -->
				<section class="speedex-panel" data-tab="tools" role="tabpanel" hidden>
					<h3><?php esc_html_e( 'One-Click Presets', 'speedex' ); ?></h3>
					<p><?php esc_html_e( 'Apply a recommended optimization profile with one click.', 'speedex' ); ?></p>
					<p>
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
							<a class="button" href="<?php echo esc_url( $preset_url ); ?>"><?php echo esc_html( $preset_text ); ?></a>
						<?php endforeach; ?>
					</p>

					<h3><?php esc_html_e( 'Export Settings (JSON)', 'speedex' ); ?></h3>
					<?php $export_json = ( new PresetsAndTransfer() )->export_json( $this->settings ); ?>
					<textarea class="speedex-code" readonly aria-label="<?php esc_attr_e( 'Export Settings (JSON)', 'speedex' ); ?>"><?php echo esc_textarea( $export_json ); ?></textarea>

					<h3><?php esc_html_e( 'Nginx Configuration', 'speedex' ); ?></h3>
					<p><?php esc_html_e( 'Copy these rules into your Nginx server block if you run Nginx.', 'speedex' ); ?></p>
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
				</section>
			</form>
		</div>
		<?php
	}

	/**
	 * Render a checkbox toggle field.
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
			<div>
				<input type="hidden" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="0">
				<input id="<?php echo esc_attr( $id ); ?>" type="checkbox" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>>
			</div>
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
	private function render_number( $key, $label, $min, $max, array $values ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (int) $values[ $key ] : $min;
		?>
		<div class="speedex-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="number" min="<?php echo esc_attr( (string) $min ); ?>" max="<?php echo esc_attr( (string) $max ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) $current ); ?>">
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
	 * @return void
	 */
	private function render_text( $key, $label, $placeholder, array $values ) {
		$id      = 'speedex-field-' . $key;
		$current = isset( $values[ $key ] ) ? (string) $values[ $key ] : '';
		?>
		<div class="speedex-field">
			<label for="<?php echo esc_attr( $id ); ?>" class="speedex-field-label"><?php echo esc_html( $label ); ?></label>
			<input id="<?php echo esc_attr( $id ); ?>" type="url" class="regular-text" placeholder="<?php echo esc_attr( $placeholder ); ?>" name="speedex_settings[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $current ); ?>">
		</div>
		<?php
	}
}
