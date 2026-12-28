<?php
/**
 * Coordinates runtime page caching, automatic purging, WooCommerce safety, and preloading.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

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
		add_action( 'switch_theme', array( $this, 'purge_all' ), 20 );
		add_action( 'comment_post', array( $this, 'on_comment_posted' ), 20, 2 );
		add_action( 'speedex_preload_cron', array( $this, 'run_preload_cron' ) );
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
		$target    = $this->page_file->path_for_request( SPEEDEX_CACHE_DIR, $host, $context['uri'], $is_mobile, $is_ssl );

		if ( '' === $target ) {
			return;
		}

		ob_start(
			function ( $buffer ) use ( $target ) {
				$status = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
				if ( 0 === $status ) {
					$status = 200;
				}
				if ( $this->can_cache_response( $buffer, $status ) ) {
					$this->store->save( $target, $buffer, (bool) $this->settings->get( 'compression', true ) );
				}

				return $buffer;
			}
		);
	}

	/**
	 * Purge cached pages when published content changes.
	 *
	 * @param int $post_id Post identifier.
	 * @return void
	 */
	public function on_content_changed( $post_id ) {
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( (int) $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( (int) $post_id ) ) {
			return;
		}

		$this->purge_all();
	}

	/**
	 * Purge cache when an approved comment is posted.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval status (1 when approved).
	 * @return void
	 */
	public function on_comment_posted( $comment_id, $comment_approved ) {
		if ( 1 === (int) $comment_approved ) {
			$this->purge_all();
		}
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

		return $this->purge->purge_all( SPEEDEX_CACHE_DIR );
	}

	/**
	 * Execute a scheduled preload batch when enabled.
	 *
	 * @return void
	 */
	public function run_preload_cron() {
		if ( ! $this->settings->get( 'page_cache', false ) || ! $this->settings->get( 'cache_preload', false ) ) {
			return;
		}

		$this->preload->run_batch();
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
