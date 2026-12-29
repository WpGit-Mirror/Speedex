<?php
/**
 * Optional WordPress bloat control and performance tweaks.
 *
 * @package Speedex
 */

namespace Speedex\Tools;

use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers lightweight, opt-in tweaks that remove unnecessary front-end and admin overhead.
 */
final class Tweaks {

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
	 * Register enabled WordPress tweak hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( $this->settings->get( 'disable_emojis', false ) ) {
			add_action( 'init', array( $this, 'disable_emojis' ) );
		}

		if ( $this->settings->get( 'disable_embeds', false ) ) {
			add_action( 'init', array( $this, 'disable_embeds' ), 20 );
		}

		if ( $this->settings->get( 'disable_xmlrpc', false ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
		}

		if ( $this->settings->get( 'hide_wp_version', false ) ) {
			remove_action( 'wp_head', 'wp_generator' );
		}

		if ( $this->settings->get( 'remove_rsd_link', false ) ) {
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( $this->settings->get( 'remove_shortlink', false ) ) {
			remove_action( 'wp_head', 'wp_shortlink_wp_head' );
		}

		if ( $this->settings->get( 'remove_feed_links', false ) ) {
			remove_action( 'wp_head', 'feed_links', 2 );
			remove_action( 'wp_head', 'feed_links_extra', 3 );
		}

		if ( $this->settings->get( 'disable_rss_feeds', false ) ) {
			add_action( 'do_feed', array( $this, 'redirect_rss_feed' ), 1 );
			add_action( 'do_feed_rdf', array( $this, 'redirect_rss_feed' ), 1 );
			add_action( 'do_feed_rss', array( $this, 'redirect_rss_feed' ), 1 );
			add_action( 'do_feed_rss2', array( $this, 'redirect_rss_feed' ), 1 );
			add_action( 'do_feed_atom', array( $this, 'redirect_rss_feed' ), 1 );
		}

		if ( $this->settings->get( 'disable_password_strength', false ) ) {
			add_action( 'wp_print_scripts', array( $this, 'disable_password_strength_meter' ), 100 );
		}

		if ( $this->settings->get( 'disable_global_styles', false ) ) {
			remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
			remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' );
		}

		if ( $this->settings->get( 'separate_block_assets', false ) ) {
			add_filter( 'should_load_separate_core_block_assets', '__return_true' );
		}

		if ( $this->settings->get( 'disable_google_maps', false ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_google_maps_scripts' ), 100 );
		}

		if ( $this->settings->get( 'disable_dashicons', false ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'disable_dashicons' ), 100 );
		}

		if ( $this->settings->get( 'remove_jquery_migrate', false ) ) {
			add_action( 'wp_default_scripts', array( $this, 'remove_jquery_migrate' ) );
		}

		if ( $this->settings->get( 'disable_self_pingbacks', false ) ) {
			add_action( 'pre_ping', array( $this, 'filter_self_pingbacks' ) );
		}

		if ( $this->settings->get( 'woo_disable_scripts', false ) || $this->settings->get( 'woo_disable_cart_fragments', false ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'optimize_woocommerce_assets' ), 99 );
		}

		$this->register_heartbeat_hooks();
	}

	/**
	 * Remove WordPress core emoji scripts, styles, and filters.
	 *
	 * @return void
	 */
	public function disable_emojis() {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'admin_print_styles', 'print_emoji_styles' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
	}

	/**
	 * Remove wp-embed and oEmbed discovery links.
	 *
	 * @return void
	 */
	public function disable_embeds() {
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_oembed_add_host_js' );
		if ( ! is_admin() ) {
			wp_deregister_script( 'wp-embed' );
		}
	}

	/**
	 * Redirect core RSS/Atom feeds back to the parent page.
	 *
	 * @return void
	 */
	public function redirect_rss_feed() {
		if ( function_exists( 'wp_safe_redirect' ) && function_exists( 'home_url' ) ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * Dequeue zxcvbn password strength meter outside core profile screens.
	 *
	 * @return void
	 */
	public function disable_password_strength_meter() {
		if ( ! is_admin() ) {
			wp_dequeue_script( 'wc-password-strength-meter' );
			wp_dequeue_script( 'zxcvbn-async' );
			wp_dequeue_script( 'password-strength-meter' );
		}
	}

	/**
	 * Dequeue Google Maps API scripts when disabled by admin settings.
	 *
	 * @return void
	 */
	public function disable_google_maps_scripts() {
		if ( is_admin() || ! isset( $GLOBALS['wp_scripts'] ) || ! is_object( $GLOBALS['wp_scripts'] ) ) {
			return;
		}
		foreach ( $GLOBALS['wp_scripts']->queue as $handle ) {
			if ( isset( $GLOBALS['wp_scripts']->registered[ $handle ] ) ) {
				$src = (string) $GLOBALS['wp_scripts']->registered[ $handle ]->src;
				if ( false !== stripos( $src, 'maps.googleapis.com' ) || false !== stripos( $src, 'maps.google.com' ) ) {
					wp_dequeue_script( $handle );
				}
			}
		}
	}

	/**
	 * Remove Dashicons stylesheet for logged-out front-end visitors.
	 *
	 * @return void
	 */
	public function disable_dashicons() {
		if ( ! is_user_logged_in() && ! is_admin() ) {
			wp_deregister_style( 'dashicons' );
		}
	}

	/**
	 * Remove jquery-migrate dependency on front-end only.
	 *
	 * @param \WP_Scripts $scripts WordPress scripts registry.
	 * @return void
	 */
	public function remove_jquery_migrate( $scripts ) {
		if ( is_admin() || ! isset( $scripts->registered['jquery'] ) ) {
			return;
		}

		$script = $scripts->registered['jquery'];
		if ( ! empty( $script->deps ) && is_array( $script->deps ) ) {
			$script->deps = array_values( array_diff( $script->deps, array( 'jquery-migrate' ) ) );
		}
	}

	/**
	 * WordPress pre_ping callback that strips self-referential pingbacks.
	 *
	 * @param array<int, string> $links Pingback URLs passed by reference.
	 * @return void
	 */
	public function filter_self_pingbacks( array &$links ) {
		$home = function_exists( 'home_url' ) ? home_url() : '';
		if ( '' !== $home ) {
			$links = $this->strip_self_pings( $links, $home );
		}
	}

	/**
	 * Strip any pingback URL belonging to the same site origin.
	 *
	 * @param array<int, string> $links    Raw pingback URL list.
	 * @param string             $home_url Site home URL.
	 * @return array<int, string> Filtered pingback URL list.
	 */
	public function strip_self_pings( array $links, $home_url ) {
		$home_url = rtrim( trim( (string) $home_url ), '/' );
		if ( '' === $home_url ) {
			return array_values( $links );
		}

		$filtered = array();
		foreach ( $links as $link ) {
			$link = (string) $link;
			if ( 0 !== stripos( $link, $home_url ) ) {
				$filtered[] = $link;
			}
		}

		return $filtered;
	}

	/**
	 * Dequeue unused WooCommerce assets and cart fragments on non-store pages.
	 *
	 * @return void
	 */
	public function optimize_woocommerce_assets() {
		if ( ! function_exists( 'is_woocommerce' ) ) {
			return;
		}

		$is_woo_page = is_woocommerce()
			|| ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() );

		if ( $this->settings->get( 'woo_disable_cart_fragments', false ) ) {
			$is_cart_or_checkout = ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() );
			if ( ! $is_cart_or_checkout ) {
				wp_dequeue_script( 'wc-cart-fragments' );
			}
		}

		if ( $this->settings->get( 'woo_disable_scripts', false ) && ! $is_woo_page ) {
			wp_dequeue_style( 'woocommerce-general' );
			wp_dequeue_style( 'woocommerce-layout' );
			wp_dequeue_style( 'woocommerce-smallscreen' );
			wp_dequeue_script( 'wc-add-to-cart' );
			wp_dequeue_script( 'woocommerce' );
		}
	}

	/**
	 * Resolve a Heartbeat policy choice into a structured action.
	 *
	 * @param string $mode One of: 'default', 'reduce', 'disable'.
	 * @return array<string, mixed> [ 'action' => 'default'|'reduce'|'disable', 'interval' => int ]
	 */
	public function resolve_heartbeat_policy( $mode ) {
		switch ( strtolower( trim( (string) $mode ) ) ) {
			case 'disable':
				return array(
					'action'   => 'disable',
					'interval' => 0,
				);
			case 'reduce':
				return array(
					'action'   => 'reduce',
					'interval' => 60,
				);
			default:
				return array(
					'action'   => 'default',
					'interval' => 15,
				);
		}
	}

	/**
	 * Register Heartbeat throttling/disabling hooks for admin, editor, and frontend.
	 *
	 * @return void
	 */
	private function register_heartbeat_hooks() {
		$admin_mode    = (string) $this->settings->get( 'heartbeat_admin', 'default' );
		$editor_mode   = (string) $this->settings->get( 'heartbeat_editor', 'default' );
		$frontend_mode = (string) $this->settings->get( 'heartbeat_frontend', 'default' );

		if ( 'default' === $admin_mode && 'default' === $editor_mode && 'default' === $frontend_mode ) {
			return;
		}

		add_action(
			'init',
			function () use ( $admin_mode, $editor_mode, $frontend_mode ) {
				$context = $this->current_heartbeat_context();
				$mode    = $admin_mode;
				if ( 'editor' === $context ) {
					$mode = $editor_mode;
				} elseif ( 'frontend' === $context ) {
					$mode = $frontend_mode;
				}

				$policy = $this->resolve_heartbeat_policy( $mode );
				if ( 'disable' === $policy['action'] ) {
					wp_deregister_script( 'heartbeat' );
				} elseif ( 'reduce' === $policy['action'] ) {
					add_filter(
						'heartbeat_settings',
						static function ( $hb_settings ) use ( $policy ) {
							$hb_settings['interval'] = (int) $policy['interval'];
							return $hb_settings;
						}
					);
				}
			},
			1
		);
	}

	/**
	 * Determine current Heartbeat context: 'frontend', 'editor', or 'admin'.
	 *
	 * @return string
	 */
	private function current_heartbeat_context() {
		if ( ! is_admin() ) {
			return 'frontend';
		}

		$pagenow = isset( $GLOBALS['pagenow'] ) ? (string) $GLOBALS['pagenow'] : '';
		if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			return 'editor';
		}

		return 'admin';
	}
}
