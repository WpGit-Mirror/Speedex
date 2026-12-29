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
				'add_missing_dimensions' => true,
				'font_display_swap'      => true,
				'product_gallery_lcp'    => true,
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
				'add_missing_dimensions' => true,
				'font_display_swap'      => true,
				'product_gallery_lcp'    => true,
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
				'product_gallery_lcp'        => true,
				'disable_emojis'             => true,
				'disable_embeds'             => true,
				'disable_dashicons'          => true,
				'remove_jquery_migrate'      => true,
				'hide_wp_version'            => true,
				'disable_self_pingbacks'     => true,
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
}
