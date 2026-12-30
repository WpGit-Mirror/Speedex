<?php
/**
 * One-click optimization presets and safe JSON settings export/import.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies Safe/Balanced/Aggressive profiles and handles validated JSON settings transfers.
 */
final class PresetsAndTransfer {

	/**
	 * Return the three built-in optimization presets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_presets() {
		return array(
			'safe'       => array(
				'page_cache'             => true,
				'browser_cache'          => true,
				'compression'            => true,
				'cache_mobile'           => true,
				'lazy_load_images'       => true,
				'add_missing_dimensions'     => true,
				'font_display_swap'          => true,
				'font_display_swap_external' => true,
				'remove_unused_preconnect'   => true,
				'product_gallery_lcp'        => true,
				'disable_emojis'         => true,
			),
			'balanced'   => array(
				'page_cache'             => true,
				'browser_cache'          => true,
				'compression'            => true,
				'cache_mobile'           => true,
				'minify_html'            => true,
				'minify_css'             => true,
				'minify_js'              => true,
				'defer_js'               => true,
				'lazy_load_images'       => true,
				'lazy_load_iframes'      => true,
				'youtube_facade'         => true,
				'perf_hints'             => true,
				'add_missing_dimensions'     => true,
				'font_display_swap'          => true,
				'font_display_swap_external' => true,
				'remove_unused_preconnect'   => true,
				'product_gallery_lcp'        => true,
				'disable_emojis'         => true,
				'disable_embeds'         => true,
				'remove_jquery_migrate'  => true,
				'hide_wp_version'        => true,
				'disable_self_pingbacks' => true,
			),
			'aggressive' => array(
				'page_cache'                 => true,
				'browser_cache'              => true,
				'compression'                => true,
				'cache_mobile'               => true,
				'cache_preload'              => true,
				'minify_html'                => true,
				'minify_css'                 => true,
				'combine_css'                => true,
				'rucss'                      => true,
				'rucss_behavior'             => 'delay',
				'minify_js'                  => true,
				'combine_js'                 => true,
				'defer_js'                   => true,
				'delay_js'                   => true,
				'lazy_load_images'           => true,
				'lazy_load_iframes'          => true,
				'lazy_load_backgrounds'      => true,
				'youtube_facade'             => true,
				'perf_hints'                 => true,
				'add_missing_dimensions'     => true,
				'font_display_swap'          => true,
				'font_display_swap_external' => true,
				'remove_unused_preconnect'   => true,
				'product_gallery_lcp'        => true,
				'disable_emojis'             => true,
				'disable_embeds'             => true,
				'disable_dashicons'          => true,
				'remove_jquery_migrate'      => true,
				'hide_wp_version'            => true,
				'disable_self_pingbacks'     => true,
				'woo_disable_scripts'        => true,
				'woo_disable_cart_fragments' => true,
				'heartbeat_frontend'         => 'disable',
				'heartbeat_admin'            => 'reduce',
			),
		);
	}

	/**
	 * Apply a named preset on top of default settings and persist it.
	 *
	 * @param string   $preset_key Preset key: 'safe', 'balanced', or 'aggressive'.
	 * @param Settings $settings   Settings repository.
	 * @return array<string, mixed>|null Sanitized saved settings, or null if preset key invalid.
	 */
	public function apply_preset( $preset_key, Settings $settings ) {
		$presets = $this->get_presets();
		$key     = strtolower( trim( (string) $preset_key ) );

		if ( ! isset( $presets[ $key ] ) ) {
			return null;
		}

		$merged = array_merge( Settings::defaults(), $presets[ $key ] );

		return $settings->update( $merged );
	}

	/**
	 * Export current plugin settings as a structured JSON payload.
	 *
	 * @param Settings $settings Settings repository.
	 * @return string JSON string.
	 */
	public function export_json( Settings $settings ) {
		$payload = array(
			'plugin'   => 'speedex',
			'version'  => defined( 'SPEEDEX_VERSION' ) ? SPEEDEX_VERSION : '0.6.2',
			'settings' => $settings->all(),
		);

		$flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES;

		return function_exists( 'wp_json_encode' )
			? (string) wp_json_encode( $payload, $flags )
			: (string) json_encode( $payload, $flags );
	}

	/**
	 * Validate and import settings from a JSON payload produced by export_json().
	 *
	 * @param string   $raw_json Raw JSON string.
	 * @param Settings $settings Settings repository.
	 * @return array<string, mixed>|null Sanitized saved settings, or null on invalid payload.
	 */
	public function import_json( $raw_json, Settings $settings ) {
		$raw_json = trim( (string) $raw_json );
		if ( '' === $raw_json ) {
			return null;
		}

		$decoded = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) || JSON_ERROR_NONE !== json_last_error() ) {
			return null;
		}

		if ( empty( $decoded['plugin'] ) || 'speedex' !== $decoded['plugin'] ) {
			return null;
		}

		if ( ! isset( $decoded['settings'] ) || ! is_array( $decoded['settings'] ) ) {
			return null;
		}

		return $settings->update( $decoded['settings'] );
	}

	/**
	 * Migrate compatible options from another installed caching/optimization plugin.
	 *
	 * @param string   $source   Source key: 'wp_rocket', 'perfmatters', 'litespeed', or 'speedino'.
	 * @param Settings $settings Settings repository.
	 * @return array<string, mixed>|null Summary with 'imported_count' and 'settings', or null if unavailable.
	 */
	public function import_from_plugin( $source, Settings $settings ) {
		if ( ! function_exists( 'get_option' ) ) {
			return null;
		}

		$source = strtolower( trim( (string) $source ) );
		$mapped = array();

		if ( 'wp_rocket' === $source ) {
			$opt = get_option( 'wp_rocket_settings', array() );
			if ( ! is_array( $opt ) || empty( $opt ) ) {
				return null;
			}
			$mapped = array(
				'cache_mobile'          => ! empty( $opt['cache_mobile'] ),
				'cache_logged_in'       => ! empty( $opt['cache_logged_user'] ),
				'cache_preload'         => ! empty( $opt['manual_preload'] ),
				'minify_css'            => ! empty( $opt['minify_css'] ),
				'minify_js'             => ! empty( $opt['minify_js'] ),
				'defer_js'              => ! empty( $opt['defer_all_js'] ),
				'delay_js'              => ! empty( $opt['delay_js'] ),
				'lazy_load_images'      => ! empty( $opt['lazyload'] ),
				'lazy_load_iframes'     => ! empty( $opt['lazyload_iframes'] ),
				'disable_emojis'        => ! empty( $opt['emoji'] ),
				'disable_embeds'        => ! empty( $opt['embeds'] ),
				'cache_exclude_urls'    => isset( $opt['cache_reject_uri'] ) ? $opt['cache_reject_uri'] : array(),
				'cache_exclude_cookies' => isset( $opt['cache_reject_cookies'] ) ? $opt['cache_reject_cookies'] : array(),
				'delay_js_exclude'      => isset( $opt['delay_js_exclusions'] ) ? $opt['delay_js_exclusions'] : array(),
			);
		} elseif ( 'perfmatters' === $source ) {
			$opt = get_option( 'perfmatters_options', array() );
			if ( ! is_array( $opt ) || empty( $opt ) ) {
				return null;
			}
			$mapped = array(
				'disable_emojis'         => ! empty( $opt['disable_emojis'] ),
				'disable_embeds'         => ! empty( $opt['disable_embeds'] ),
				'disable_xmlrpc'         => ! empty( $opt['disable_xmlrpc'] ),
				'disable_dashicons'      => ! empty( $opt['disable_dashicons'] ),
				'remove_jquery_migrate'  => ! empty( $opt['remove_jquery_migrate'] ),
				'hide_wp_version'        => ! empty( $opt['hide_wp_version'] ),
				'remove_rsd_link'        => ! empty( $opt['remove_rsd_link'] ),
				'remove_shortlink'       => ! empty( $opt['remove_shortlink'] ),
				'disable_self_pingbacks' => ! empty( $opt['disable_self_pingbacks'] ),
				'disable_google_fonts'   => ! empty( $opt['disable_google_fonts'] ),
				'lazy_load_images'       => ! empty( $opt['lazyload']['lazy_loading'] ),
				'lazy_load_iframes'      => ! empty( $opt['lazyload']['lazy_loading_iframes'] ),
				'defer_js'               => ! empty( $opt['assets']['defer_js'] ),
				'delay_js'               => ! empty( $opt['assets']['delay_js'] ),
			);
		} elseif ( 'litespeed' === $source ) {
			$opt = get_option( 'litespeed.conf.cache', null );
			if ( null === $opt ) {
				return null;
			}
			$mapped = array(
				'page_cache'            => (bool) get_option( 'litespeed.conf.cache', false ),
				'cache_mobile'          => (bool) get_option( 'litespeed.conf.cache-mobile', true ),
				'cache_logged_in'       => (bool) get_option( 'litespeed.conf.cache-priv', false ),
				'minify_css'            => (bool) get_option( 'litespeed.conf.optm-css_min', false ),
				'combine_css'           => (bool) get_option( 'litespeed.conf.optm-css_comb', false ),
				'minify_js'             => (bool) get_option( 'litespeed.conf.optm-js_min', false ),
				'combine_js'            => (bool) get_option( 'litespeed.conf.optm-js_comb', false ),
				'minify_html'           => (bool) get_option( 'litespeed.conf.optm-html_min', false ),
				'lazy_load_images'      => (bool) get_option( 'litespeed.conf.media-lazy', false ),
				'lazy_load_iframes'     => (bool) get_option( 'litespeed.conf.media-iframe_lazy', false ),
				'browser_cache'         => (bool) get_option( 'litespeed.conf.cache-browser', false ),
				'cache_exclude_urls'    => get_option( 'litespeed.conf.cache-exc', array() ),
				'cache_exclude_cookies' => get_option( 'litespeed.conf.cache-exc_cookies', array() ),
			);
		} elseif ( 'speedino' === $source ) {
			$opt = get_option( 'speedino_settings', array() );
			if ( ! is_array( $opt ) || empty( $opt ) ) {
				return null;
			}
			$known_keys = array_keys( Settings::defaults() );
			foreach ( $known_keys as $k ) {
				if ( array_key_exists( $k, $opt ) ) {
					$mapped[ $k ] = $opt[ $k ];
				}
			}
			// Map renamed Speedino keys to their Speedex equivalents.
			$key_aliases = array(
				'disable_password_strength_meter' => 'disable_password_strength',
				'remove_global_styles'            => 'disable_global_styles',
				'separate_block_styles'           => 'separate_block_assets',
			);
			foreach ( $key_aliases as $src_key => $dst_key ) {
				if ( array_key_exists( $src_key, $opt ) ) {
					$mapped[ $dst_key ] = $opt[ $src_key ];
				}
			}
		} else {
			return null;
		}

		if ( empty( $mapped ) ) {
			return null;
		}

		$merged = array_merge( $settings->all(), $mapped );
		$saved  = $settings->update( $merged );

		return array(
			'imported_count' => count( $mapped ),
			'settings'       => $saved,
		);
	}
}
