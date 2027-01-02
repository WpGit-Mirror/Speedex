<?php
/**
 * Coordinates runtime page caching, automatic purging, WooCommerce safety, and preloading.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

use Speedex\Optimize\HtmlPipeline;
use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates HTML output caching and lifecycle invalidation hooks.
 */
final class PageCacheManager {

	/**
	 * Settings repository.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Request rules evaluator.
	 *
	 * @var Rules
	 */
	private $rules;

	/**
	 * Cache file path resolver.
	 *
	 * @var PageFile
	 */
	private $page_file;

	/**
	 * Disk cache storage handler.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Cache invalidation handler.
	 *
	 * @var Purge
	 */
	private $purge;

	/**
	 * Cache preloader.
	 *
	 * @var Preload
	 */
	private $preload;

	/**
	 * Constructor.
	 *
	 * @param Settings      $settings  Plugin settings.
	 * @param Rules|null    $rules     Optional Rules instance.
	 * @param PageFile|null $page_file Optional PageFile instance.
	 * @param Store|null    $store     Optional Store instance.
	 * @param Purge|null    $purge     Optional Purge instance.
	 * @param Preload|null  $preload   Optional Preload instance.
	 */
	public function __construct(
		Settings $settings,
		Rules $rules = null,
		PageFile $page_file = null,
		Store $store = null,
		Purge $purge = null,
		Preload $preload = null
	) {
		$this->settings  = $settings;
		$this->rules     = null === $rules ? new Rules() : $rules;
		$this->page_file = null === $page_file ? new PageFile() : $page_file;
		$this->store     = null === $store ? new Store() : $store;
		$this->purge     = null === $purge ? new Purge( $this->page_file ) : $purge;
		$this->preload   = null === $preload ? new Preload() : $preload;
	}

	/**
	 * Register WordPress runtime hooks for page caching, purging, and preload.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'template_redirect', array( $this, 'maybe_start_buffer' ), 0 );
		add_action( 'save_post', array( $this, 'on_content_changed' ), 20 );
		add_action( 'deleted_post', array( $this, 'on_content_changed' ), 20 );
		add_action( 'transition_post_status', array( $this, 'on_post_status_changed' ), 20, 3 );
		add_action( 'switch_theme', array( $this, 'purge_all' ), 20 );
		add_action( 'activated_plugin', array( $this, 'purge_all' ), 20 );
		add_action( 'deactivated_plugin', array( $this, 'purge_all' ), 20 );
		add_action( 'deleted_plugin', array( $this, 'purge_all' ), 20 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_all' ), 20 );
		add_action( 'wp_update_nav_menu', array( $this, 'purge_all' ), 20 );
		add_action( 'customize_save_after', array( $this, 'purge_all' ), 20 );
		add_action( 'update_option_sidebars_widgets', array( $this, 'purge_all' ), 20 );
		add_action( 'woocommerce_update_product', array( $this, 'on_content_changed' ), 20 );
		add_action( 'woocommerce_new_product', array( $this, 'on_content_changed' ), 20 );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_content_changed' ), 20 );
		add_action( 'comment_post', array( $this, 'on_comment_posted' ), 20, 2 );
		add_filter( 'cron_schedules', array( $this, 'register_cron_interval' ) );
		add_action( 'speedex_preload_cron', array( $this, 'run_preload_cron' ) );
		add_action( 'speedex_preload_sweep_cron', array( $this, 'run_preload_sweep_cron' ) );
		$this->ensure_preload_sweep_scheduled();
	}

	/**
	 * Purge ONLY the affected post/page/CPT URL (plus its archive and homepage) when status transitions.
	 *
	 * @param string        $new_status New post status.
	 * @param string        $old_status Previous post status.
	 * @param \WP_Post|null $post       Optional post object.
	 * @return void
	 */
	public function on_post_status_changed( $new_status, $old_status, $post = null ) {
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return;
		}
		if ( is_object( $post ) && ! empty( $post->ID ) ) {
			$this->purge_and_requeue_post( (int) $post->ID );
		}
	}

	/**
	 * Check whether the current request is a dynamic WooCommerce page that must not be cached.
	 *
	 * @return bool
	 */
	public function is_dynamic_woocommerce_page() {
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return true;
		}
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return true;
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			return true;
		}

		return false;
	}

	/**
	 * Verify whether rendered output is safe to persist as a cached HTML page.
	 *
	 * @param string $html      Rendered response body.
	 * @param int    $http_code HTTP response status code.
	 * @return bool
	 */
	public function can_cache_response( $html, $http_code = 200 ) {
		if ( 200 !== (int) $http_code ) {
			return false;
		}

		if ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) {
			return false;
		}

		$trimmed = trim( (string) $html );
		if ( '' === $trimmed || strlen( $trimmed ) < 20 ) {
			return false;
		}

		if ( false === stripos( $trimmed, '<html' ) || false === stripos( $trimmed, '</html>' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Start output buffering on eligible front-end requests when page caching is enabled.
	 *
	 * @return void
	 */
	public function maybe_start_buffer() {
		if ( ! $this->settings->get( 'page_cache', false ) ) {
			return;
		}

		if ( is_admin() || is_user_logged_in() || is_feed() || is_preview() || is_search() || is_404() ) {
			return;
		}

		// Never buffer or optimize Elementor editor / preview iframes.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page-builder preview bypass check.
		if ( isset( $_GET['elementor-preview'] ) || ( isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( $_GET['action'] ) ) ) ) {
			return;
		}

		if ( $this->is_dynamic_woocommerce_page() ) {
			return;
		}

		$context = array(
			'method'              => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET',
			'uri'                 => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/',
			'query'               => $this->sanitized_query_keys(),
			'cookies'             => $this->sanitized_cookie_keys(),
			'user_agent'          => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'ignored_params'      => (array) $this->settings->get( 'cache_ignored_params', array() ),
			'pagination_params'   => (array) $this->settings->get( 'cache_pagination_params', Rules::PAGINATION_PARAMS ),
			'exclude_urls'        => (array) $this->settings->get( 'cache_exclude_urls', array() ),
			'exclude_cookies'     => (array) $this->settings->get( 'cache_exclude_cookies', array() ),
			'exclude_user_agents' => (array) $this->settings->get( 'cache_exclude_user_agents', array() ),
		);

		if ( ! $this->rules->is_cacheable_request( $context ) ) {
			return;
		}

		$host      = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$is_mobile = (bool) $this->settings->get( 'cache_mobile', true ) && $this->rules->is_mobile( $context['user_agent'] );
		$is_ssl    = function_exists( 'is_ssl' ) ? is_ssl() : false;
		$target    = $this->page_file->path_for_request( SPEEDEX_CACHE_DIR, $host, $context['uri'], $is_mobile, $is_ssl, $context['pagination_params'] );

		if ( '' === $target ) {
			return;
		}

		// Bypass cache serving when ?nospeedex=1, SPEEDEX_DISABLE, or background Preload refresh is active.
		$is_preload_req = isset( $_SERVER['HTTP_X_SPEEDEX_PRELOAD'] ) && '1' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SPEEDEX_PRELOAD'] ) );
		$pipeline       = new HtmlPipeline( $this->settings );
		if ( ! $pipeline->is_bypassed() && ! $is_preload_req ) {
			$ttl_seconds = max( 60, (int) $this->settings->get( 'cache_lifespan', 1 ) * 3600 );
			if ( is_file( $target ) && is_readable( $target ) ) {
				$mtime       = filemtime( $target );
				$cache_state = ( false !== $mtime && ( time() - $mtime ) < $ttl_seconds ) ? 'HIT' : 'STALE';
				if ( 'STALE' === $cache_state && $this->settings->get( 'cache_preload', false ) && '' !== $host ) {
					$scheme      = $is_ssl ? 'https' : 'http';
					$current_url = $scheme . '://' . $host . $context['uri'];
					$swr_key     = 'speedex_swr_' . substr( md5( $current_url ), 0, 12 );
					if ( function_exists( 'get_transient' ) && ! get_transient( $swr_key ) ) {
						if ( function_exists( 'set_transient' ) ) {
							set_transient( $swr_key, 1, 300 );
						}
						$this->preload->enqueue_urls( array( $current_url ) );
						$this->schedule_preload_soon();
					}
				}
				if ( ! headers_sent() ) {
					header( 'Content-Type: text/html; charset=UTF-8' );
					header( 'X-Speedex-Cache: ' . $cache_state );
					if ( $this->settings->get( 'cache_samples', false ) ) {
						header( 'Server-Timing: speedex;desc="' . strtolower( $cache_state ) . '"' );
					}
				}
				$accept   = isset( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ? (string) sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_ENCODING'] ) ) : '';
				$zlib_raw = strtolower( trim( (string) ini_get( 'zlib.output_compression' ) ) );
				$zlib_on  = ( '' !== $zlib_raw && '0' !== $zlib_raw && 'off' !== $zlib_raw );
				$handlers = function_exists( 'ob_list_handlers' ) ? ob_list_handlers() : array();
				$ob_gz    = is_array( $handlers ) && in_array( 'ob_gzhandler', $handlers, true );
				if ( ! headers_sent() && ! $zlib_on && ! $ob_gz ) {
					if ( false !== stripos( $accept, 'br' ) && is_file( $target . '.br' ) && is_readable( $target . '.br' ) ) {
						header( 'Content-Encoding: br' );
						header( 'Vary: Accept-Encoding' );
						$br_size = filesize( $target . '.br' );
						if ( false !== $br_size ) {
							header( 'Content-Length: ' . $br_size );
						}
						readfile( $target . '.br' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams pre-compressed local static cache file.
						exit;
					}
					if ( false !== stripos( $accept, 'gzip' ) && is_file( $target . '.gz' ) && is_readable( $target . '.gz' ) ) {
						header( 'Content-Encoding: gzip' );
						header( 'Vary: Accept-Encoding' );
						$gz_size = filesize( $target . '.gz' );
						if ( false !== $gz_size ) {
							header( 'Content-Length: ' . $gz_size );
						}
						readfile( $target . '.gz' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams pre-compressed local static cache file.
						exit;
					}
				}
				readfile( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams local static HTML cache file.
				exit;
			}
		}

		if ( ! headers_sent() ) {
			header( 'X-Speedex-Cache: MISS' );
			if ( $this->settings->get( 'cache_samples', false ) ) {
				header( 'Server-Timing: speedex;desc="miss"' );
			}
		}

		ob_start(
			function ( $buffer ) use ( $target, $pipeline ) {
				$status = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
				if ( 0 === $status ) {
					$status = 200;
				}
				if ( $this->can_cache_response( $buffer, $status ) ) {
					$buffer = $pipeline->process( $buffer );
					$this->store->save( $target, $buffer, (bool) $this->settings->get( 'compression', true ) );
				}

				return $buffer;
			}
		);
	}

	/**
	 * Purge and re-queue ONLY the changed post/page/CPT (never wipes unrelated cache files).
	 *
	 * @param int|\WC_Product $post_id Post/product identifier or product object.
	 * @return void
	 */
	public function on_content_changed( $post_id ) {
		if ( is_object( $post_id ) && method_exists( $post_id, 'get_id' ) ) {
			$post_id = (int) $post_id->get_id();
		}
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$this->purge_and_requeue_post( $post_id );
	}

	/**
	 * Purge cached files for a single published public post/page/CPT, its archive, and homepage,
	 * then place those exact URLs at the front of the preload queue.
	 *
	 * @param int $post_id Post identifier.
	 * @return int Number of URLs purged and re-queued.
	 */
	public function purge_and_requeue_post( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 ) {
			return 0;
		}

		if ( function_exists( 'get_post' ) ) {
			$post = get_post( $post_id );
			if ( ! $post || ! isset( $post->post_status ) || 'publish' !== $post->post_status ) {
				return 0;
			}
			if ( function_exists( 'is_post_type_viewable' ) && ! empty( $post->post_type ) && ! is_post_type_viewable( $post->post_type ) ) {
				return 0;
			}
		}

		$targets = array();
		if ( function_exists( 'get_permalink' ) ) {
			$permalink = get_permalink( $post_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$targets[] = $permalink;
			}
		}
		if ( function_exists( 'get_post_type' ) && function_exists( 'get_post_type_archive_link' ) ) {
			$archive = get_post_type_archive_link( get_post_type( $post_id ) );
			if ( is_string( $archive ) && '' !== $archive ) {
				$targets[] = $archive;
			}
		}
		if ( function_exists( 'home_url' ) ) {
			$targets[] = home_url( '/' );
		}

		$targets = array_values( array_unique( $targets ) );
		foreach ( $targets as $url ) {
			$this->purge_url( $url );
		}

		if ( ! empty( $targets ) && $this->settings->get( 'page_cache', false ) && $this->settings->get( 'cache_preload', false ) ) {
			$this->preload->enqueue_urls( $targets );
			$this->schedule_preload_soon();
		}

		return count( $targets );
	}

	/**
	 * Purge and re-queue ONLY the commented post when an approved comment is posted.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval status (1 when approved).
	 * @return void
	 */
	public function on_comment_posted( $comment_id, $comment_approved ) {
		if ( 1 !== (int) $comment_approved ) {
			return;
		}
		if ( function_exists( 'get_comment' ) ) {
			$comment = get_comment( (int) $comment_id );
			if ( $comment && ! empty( $comment->comment_post_ID ) ) {
				$this->purge_and_requeue_post( (int) $comment->comment_post_ID );
			}
		}
	}

	/**
	 * Purge cached desktop/mobile and HTTP/HTTPS variants for a single URL.
	 *
	 * @param string $url Target absolute URL to purge.
	 * @return int Number of deleted cached files.
	 */
	public function purge_url( $url ) {
		if ( ! defined( 'SPEEDEX_CACHE_DIR' ) ) {
			return 0;
		}

		$url = trim( (string) $url );
		if ( '' === $url ) {
			return 0;
		}

		$is_wildcard = '*' === substr( $url, -1 );
		$clean_url   = $is_wildcard ? rtrim( $url, '*' ) : $url;

		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $clean_url ) : parse_url( $clean_url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Fallback when WP is not bootstrapped.
		$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		$query = isset( $parts['query'] ) && '' !== $parts['query'] ? '?' . (string) $parts['query'] : '';

		if ( '' === $host && function_exists( 'home_url' ) ) {
			$home_parts = wp_parse_url( home_url( '/' ) );
			$host       = isset( $home_parts['host'] ) ? strtolower( (string) $home_parts['host'] ) : '';
		}

		if ( '' === $host ) {
			return 0;
		}

		if ( $is_wildcard ) {
			return (int) $this->purge->purge_prefix( SPEEDEX_CACHE_DIR, $host, $path );
		}

		return (int) $this->purge->purge_url( SPEEDEX_CACHE_DIR, $host, $path . $query );
	}

	/**
	 * Purge the entire Speedex page cache.
	 *
	 * @return bool
	 */
	public function purge_all() {
		if ( ! defined( 'SPEEDEX_CACHE_DIR' ) ) {
			return false;
		}

		$result = $this->purge->purge_all( SPEEDEX_CACHE_DIR );

		if ( $this->settings->get( 'page_cache', false ) && $this->settings->get( 'cache_preload', false ) ) {
			$this->preload->schedule_discovery();
			$this->schedule_preload_soon();
		}

		return $result;
	}

	/**
	 * Queue all public URLs and immediately warm a first batch for manual Preload clicks.
	 *
	 * @param int $immediate_batch Number of URLs to warm synchronously.
	 * @return array<string, int> Summary with 'attempted', 'succeeded', and 'remaining'.
	 */
	public function start_manual_preload( $immediate_batch = 2 ) {
		$this->preload->clear_discovery();
		$this->preload->queue_all();
		$this->preload->record_last_run();
		$warm_mobile = (bool) $this->settings->get( 'cache_mobile', true );
		$summary     = $this->preload->run_next_batch( min( 2, max( 1, (int) $immediate_batch ) ), $warm_mobile );
		if ( $summary['remaining'] > 0 ) {
			$this->schedule_preload_soon();
		}

		return $summary;
	}

	/**
	 * Register a 1-minute WP-Cron schedule for continuous background preload ticks.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing cron schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_cron_interval( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		if ( ! isset( $schedules['speedex_minute'] ) ) {
			$schedules['speedex_minute'] = array(
				'interval' => 60,
				'display'  => __( 'Every Minute (Speedex Preload)', 'speedex' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedule a recurring 1-minute background preload event if none is already pending.
	 *
	 * @return void
	 */
	private function schedule_preload_soon() {
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( 'speedex_preload_cron' ) ) {
			if ( function_exists( 'wp_schedule_event' ) ) {
				wp_schedule_event( time() + 10, 'speedex_minute', 'speedex_preload_cron' );
			} elseif ( function_exists( 'wp_schedule_single_event' ) ) {
				wp_schedule_single_event( time() + 15, 'speedex_preload_cron' );
			}
		}
	}

	/**
	 * Execute the next queued preload batch (desktop + mobile) and stop cron when empty.
	 *
	 * @return void
	 */
	public function run_preload_cron() {
		if ( ! $this->settings->get( 'page_cache', false ) ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'speedex_preload_cron' );
			}
			return;
		}

		if ( $this->preload->needs_discovery() ) {
			if ( $this->settings->get( 'cache_preload', false ) ) {
				$this->preload->discover_sitemap_step();
			} else {
				$this->preload->clear_discovery();
			}
		}

		$warm_mobile = (bool) $this->settings->get( 'cache_mobile', true );
		$summary     = $this->preload->run_next_batch( Preload::DEFAULT_BATCH_SIZE, $warm_mobile );
		$has_more    = $summary['remaining'] > 0 || $this->preload->needs_discovery() || $this->preload->retry_count() > 0;
		if ( ! $has_more ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'speedex_preload_cron' );
			}
		} else {
			$this->schedule_preload_soon();
		}
	}

	/**
	 * Ensure the lightweight hourly preload sweep cron is scheduled only when cache preload is active.
	 *
	 * @return void
	 */
	private function ensure_preload_sweep_scheduled() {
		if ( ! function_exists( 'wp_next_scheduled' ) ) {
			return;
		}
		if ( $this->settings->get( 'page_cache', false ) && $this->settings->get( 'cache_preload', false ) ) {
			if ( ! wp_next_scheduled( 'speedex_preload_sweep_cron' ) && function_exists( 'wp_schedule_event' ) ) {
				wp_schedule_event( time() + 3600, 'hourly', 'speedex_preload_sweep_cron' );
			}
		} elseif ( wp_next_scheduled( 'speedex_preload_sweep_cron' ) && function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( 'speedex_preload_sweep_cron' );
		}
	}

	/**
	 * Periodically re-queue site URLs when the preload queue is idle so cached pages stay fresh.
	 *
	 * @return void
	 */
	public function run_preload_sweep_cron() {
		if ( ! $this->settings->get( 'page_cache', false ) || ! $this->settings->get( 'cache_preload', false ) ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( 'speedex_preload_sweep_cron' );
			}
			return;
		}
		$lifespan_seconds = max( 1, (int) $this->settings->get( 'cache_lifespan', 1 ) ) * 3600;
		$last_run         = $this->preload->get_last_run();
		if ( $last_run > 0 && ( time() - $last_run ) < $lifespan_seconds ) {
			return;
		}
		if ( 0 === $this->preload->queue_count() && ! $this->preload->needs_discovery() ) {
			$this->preload->record_last_run();
			$this->preload->schedule_discovery();
			$this->schedule_preload_soon();
		}
	}

	/**
	 * Extract sanitized query parameter names for cacheability checks.
	 *
	 * @return array<string, string>
	 */
	private function sanitized_query_keys() {
		$keys = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cache eligibility inspection.
		if ( isset( $_GET ) && is_array( $_GET ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cache eligibility inspection.
			foreach ( array_keys( $_GET ) as $key ) {
				$clean          = sanitize_key( wp_unslash( (string) $key ) );
				$keys[ $clean ] = '1';
			}
		}

		return $keys;
	}

	/**
	 * Extract sanitized cookie names for cacheability checks.
	 *
	 * @return array<string, string>
	 */
	private function sanitized_cookie_keys() {
		$keys = array();
		if ( isset( $_COOKIE ) && is_array( $_COOKIE ) ) {
			foreach ( array_keys( $_COOKIE ) as $name ) {
				$clean          = sanitize_text_field( wp_unslash( (string) $name ) );
				$keys[ $clean ] = '1';
			}
		}

		return $keys;
	}
}
