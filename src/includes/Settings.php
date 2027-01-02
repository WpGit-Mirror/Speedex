<?php
/**
 * Plugin settings schema, sanitization, and storage.
 *
 * @package Speedex
 */

namespace Speedex;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages Speedex plugin configuration with strict typing and sanitization.
 */
final class Settings {

	/**
	 * WordPress option key storing plugin settings.
	 */
	const OPTION = 'speedex_settings';

	/**
	 * WordPress option key storing internal schema version.
	 */
	const DB_VERSION_OPTION = 'speedex_db_version';

	/**
	 * Current schema version number.
	 */
	const DB_VERSION = 1;

	/**
	 * Cached settings values for the current request.
	 *
	 * @var array<string, mixed>|null
	 */
	private $values = null;

	/**
	 * Define the complete typed settings schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema() {
		return array(
			// Page Cache & Web Server.
			'page_cache'                 => array(
				'type'    => 'bool',
				'default' => false,
			),
			'server_mode'                => array(
				'type'    => 'choice',
				'default' => 'auto',
				'choices' => array( 'auto', 'litespeed', 'apache', 'nginx', 'php' ),
			),
			'browser_cache'              => array(
				'type'    => 'bool',
				'default' => false,
			),
			'compression'                => array(
				'type'    => 'bool',
				'default' => true,
			),
			'cache_mobile'               => array(
				'type'    => 'bool',
				'default' => true,
			),
			'cache_logged_in'            => array(
				'type'    => 'bool',
				'default' => false,
			),
			'cache_preload'              => array(
				'type'    => 'bool',
				'default' => false,
			),
			'cache_samples'              => array(
				'type'    => 'bool',
				'default' => false,
			),
			'cache_lifespan'             => array(
				'type'    => 'int',
				'default' => 1,
				'min'     => 1,
				'max'     => 720,
			),
			'prefetch_links'             => array(
				'type'    => 'bool',
				'default' => true,
			),
			'cache_exclude_urls'         => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'uri',
			),
			'cache_exclude_cookies'      => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'cookie',
			),
			'cache_ignore_cookies'       => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'cookie',
			),
			'cache_exclude_user_agents'  => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'user_agent',
			),
			'cache_ignored_params'       => array(
				'type'    => 'list',
				'default' => self::default_ignored_params(),
				'filter'  => 'param',
			),
			'cache_pagination_params'    => array(
				'type'    => 'list',
				'default' => array( 'pg', 'page', 'paged', 'product-page', 'cpage' ),
				'filter'  => 'param',
			),

			// Assets & Core Web Vitals (INP / TBT / FCP).
			'minify_html'                => array(
				'type'    => 'bool',
				'default' => false,
			),
			'minify_css'                 => array(
				'type'    => 'bool',
				'default' => false,
			),
			'minify_css_exclude'         => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'combine_css'                => array(
				'type'    => 'bool',
				'default' => false,
			),
			'reduce_asset_requests'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'rucss'                      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'rucss_behavior'             => array(
				'type'    => 'choice',
				'default' => 'delay',
				'choices' => array( 'delay', 'async', 'remove' ),
			),
			'rucss_exclude'              => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'rucss_safelist'             => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'selector',
			),
			'minify_js'                  => array(
				'type'    => 'bool',
				'default' => false,
			),
			'minify_js_exclude'          => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'combine_js'                 => array(
				'type'    => 'bool',
				'default' => false,
			),
			'combine_js_exclude'         => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'defer_js'                   => array(
				'type'    => 'bool',
				'default' => false,
			),
			'defer_js_exclude'           => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'delay_js'                   => array(
				'type'    => 'bool',
				'default' => false,
			),
			'delay_js_exclude'           => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'snippet',
			),
			'delay_selected'             => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'handle',
			),
			'delay_selected_scope'       => array(
				'type'    => 'choice',
				'default' => 'home',
				'choices' => array( 'home', 'site' ),
			),

			// Fonts & Resource Hints.
			'local_google_fonts'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'font_display_swap'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			'font_display_swap_external' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_google_fonts'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'remove_unused_preconnect'   => array(
				'type'    => 'bool',
				'default' => false,
			),
			'preconnect_domains'         => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'origin',
			),
			'dns_prefetch_domains'       => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'origin',
			),
			'preload_fonts'              => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),

			// Media, LCP & CLS.
			'lazy_load_images'           => array(
				'type'    => 'bool',
				'default' => false,
			),
			'lazy_load_iframes'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'lazy_load_backgrounds'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'youtube_facade'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'lazy_load_exclude_first'    => array(
				'type'    => 'int',
				'default' => 3,
				'min'     => 0,
				'max'     => 20,
			),
			'lazy_load_exclude'          => array(
				'type'    => 'list',
				'default' => array(),
				'filter'  => 'asset',
			),
			'perf_hints'                 => array(
				'type'    => 'bool',
				'default' => false,
			),
			'product_gallery_lcp'        => array(
				'type'    => 'bool',
				'default' => true,
			),
			'add_missing_dimensions'     => array(
				'type'    => 'bool',
				'default' => true,
			),
			'serve_webp_avif'            => array(
				'type'    => 'bool',
				'default' => false,
			),
			'image_convert_auto'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'image_convert_format'       => array(
				'type'    => 'choice',
				'default' => 'webp',
				'choices' => array( 'webp', 'avif' ),
			),
			'image_convert_quality'      => array(
				'type'    => 'int',
				'default' => 88,
				'min'     => 60,
				'max'     => 100,
			),
			'image_convert_skip_larger'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'cdn_enabled'                => array(
				'type'    => 'bool',
				'default' => false,
			),
			'cdn_url'                    => array(
				'type'    => 'url',
				'default' => '',
			),

			// Database Optimization.
			'db_clean_revisions'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_keep_revisions'          => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 100,
			),
			'db_clean_auto_drafts'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_clean_trashed_posts'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_clean_spam_comments'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_clean_trashed_comments'  => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_clean_expired_transients' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_optimize_tables'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_innodb_enabled'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_orphan_scan_enabled'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'db_require_backup_confirm'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'db_schedule'                => array(
				'type'    => 'choice',
				'default' => 'off',
				'choices' => array( 'off', 'daily', 'weekly', 'monthly' ),
			),

			// Tweaks & Bloat Control.
			'disable_emojis'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_embeds'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_xmlrpc'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_dashicons'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'remove_jquery_migrate'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'hide_wp_version'            => array(
				'type'    => 'bool',
				'default' => false,
			),
			'remove_rsd_link'            => array(
				'type'    => 'bool',
				'default' => false,
			),
			'remove_shortlink'           => array(
				'type'    => 'bool',
				'default' => false,
			),
			'remove_feed_links'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_rss_feeds'          => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_password_strength'  => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_global_styles'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'separate_block_assets'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_google_maps'        => array(
				'type'    => 'bool',
				'default' => false,
			),
			'disable_self_pingbacks'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'woo_disable_scripts'        => array(
				'type'    => 'bool',
				'default' => false,
			),
			'woo_disable_cart_fragments' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'heartbeat_admin'            => array(
				'type'    => 'choice',
				'default' => 'default',
				'choices' => array( 'default', 'reduce', 'disable' ),
			),
			'heartbeat_editor'           => array(
				'type'    => 'choice',
				'default' => 'default',
				'choices' => array( 'default', 'reduce', 'disable' ),
			),
			'heartbeat_frontend'         => array(
				'type'    => 'choice',
				'default' => 'default',
				'choices' => array( 'default', 'reduce', 'disable' ),
			),
		);
	}

	/**
	 * Default tracking query parameters ignored by page caching.
	 *
	 * @return array<int, string>
	 */
	public static function default_ignored_params() {
		return array(
			// Google / GA4 / UTM.
			'utm_source',
			'utm_medium',
			'utm_campaign',
			'utm_expid',
			'utm_term',
			'utm_content',
			'utm_id',
			'utm_source_platform',
			'utm_creative_format',
			'utm_marketing_tactic',
			'_ga',
			'_gl',
			// Google Ads / Shopping / Microsoft Ads.
			'gclid',
			'gclsrc',
			'gbraid',
			'wbraid',
			'gad',
			'gad_source',
			'gad_campaignid',
			'gadid',
			'srsltid',
			'msclkid',
			'campaignid',
			'adgroupid',
			'adid',
			// Meta / Facebook.
			'fb_action_ids',
			'fb_action_types',
			'fb_source',
			'fbclid',
			'fbadid',
			// Matomo / Piwik.
			'mtm_source',
			'mtm_medium',
			'mtm_campaign',
			'mtm_keyword',
			'mtm_cid',
			'mtm_content',
			'pk_source',
			'pk_medium',
			'pk_campaign',
			'pk_keyword',
			'pk_cid',
			'pk_content',
			// Email marketing & affiliate attribution.
			'mc_cid',
			'mc_eid',
			'_ke',
			'_kx',
			'vgo_ee',
			'dm_i',
			'epik',
			'sscid',
			'ef_id',
			's_kwcid',
			'mkwid',
			'pcrid',
			'trk_contact',
			'trk_msg',
			'trk_module',
			'trk_sid',
			'_bta_tid',
			'_bta_c',
			'gdfms',
			'gdftrk',
			'gdffi',
			'ssp_iabi',
			'ssp_iaba',
		);
	}

	/**
	 * Return default values for every setting key.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		$defaults = array();

		foreach ( self::schema() as $key => $spec ) {
			$defaults[ $key ] = $spec['default'];
		}

		return $defaults;
	}

	/**
	 * Ensure the settings option exists in the database with autoload disabled.
	 *
	 * @return void
	 */
	public function ensure_defaults() {
		$existing = get_option( self::OPTION, null );

		if ( null === $existing ) {
			add_option( self::OPTION, self::defaults(), '', false );
			$this->values = self::defaults();
		}
	}

	/**
	 * Load all settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public function all() {
		if ( null !== $this->values ) {
			return $this->values;
		}

		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$this->values = array_merge( self::defaults(), self::sanitize( $stored ) );

		return $this->values;
	}

	/**
	 * Retrieve a single setting value.
	 *
	 * @param string $key     Setting key name.
	 * @param mixed  $default Optional fallback value if key is unknown.
	 * @return mixed
	 */
	public function get( $key, $default = null ) {
		$all = $this->all();

		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}

		return $default;
	}

	/**
	 * Sanitize and persist updated settings.
	 *
	 * @param array<string, mixed> $input Raw settings input.
	 * @return array<string, mixed> Sanitized settings saved to database.
	 */
	public function update( array $input ) {
		$clean        = self::sanitize( $input );
		$merged       = array_merge( self::defaults(), $clean );
		$this->values = $merged;

		update_option( self::OPTION, $merged, false );

		return $merged;
	}

	/**
	 * Reset in-memory settings cache.
	 *
	 * @return void
	 */
	public function flush_cache() {
		$this->values = null;
	}

	/**
	 * Sanitize an array of raw settings strictly against the schema.
	 *
	 * @param mixed $raw Raw input array.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $raw ) {
		if ( ! is_array( $raw ) ) {
			return self::defaults();
		}

		$schema = self::schema();
		$clean  = array();

		foreach ( $schema as $key => $spec ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = $spec['default'];
				continue;
			}

			$value = $raw[ $key ];

			switch ( $spec['type'] ) {
				case 'bool':
					$clean[ $key ] = (bool) $value;
					break;

				case 'int':
					$int_val = is_numeric( $value ) ? (int) $value : (int) $spec['default'];
					if ( isset( $spec['min'] ) && $int_val < $spec['min'] ) {
						$int_val = (int) $spec['min'];
					}
					if ( isset( $spec['max'] ) && $int_val > $spec['max'] ) {
						$int_val = (int) $spec['max'];
					}
					$clean[ $key ] = $int_val;
					break;

				case 'choice':
					$choice        = is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
					$choices       = isset( $spec['choices'] ) && is_array( $spec['choices'] ) ? $spec['choices'] : array();
					$clean[ $key ] = in_array( $choice, $choices, true ) ? $choice : $spec['default'];
					break;

				case 'url':
					$url           = is_scalar( $value ) ? esc_url_raw( trim( (string) $value ) ) : '';
					$clean[ $key ] = $url;
					break;

				case 'list':
					$filter        = isset( $spec['filter'] ) ? (string) $spec['filter'] : 'text';
					$clean[ $key ] = self::sanitize_list( $value, $filter );
					break;

				default:
					$clean[ $key ] = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $spec['default'];
					break;
			}
		}

		return $clean;
	}

	/**
	 * Sanitize a list setting from an array or newline-separated string.
	 *
	 * @param mixed  $value  Raw list value.
	 * @param string $filter Item filter identifier.
	 * @return array<int, string>
	 */
	private static function sanitize_list( $value, $filter ) {
		if ( is_string( $value ) ) {
			$items = preg_split( '/\r\n|\r|\n/', $value );
		} elseif ( is_array( $value ) ) {
			$items = $value;
		} else {
			return array();
		}

		if ( ! is_array( $items ) ) {
			return array();
		}

		$result = array();
		foreach ( $items as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			$sanitized = self::filter_item( trim( (string) $item ), $filter );
			if ( '' !== $sanitized && ! in_array( $sanitized, $result, true ) ) {
				$result[] = $sanitized;
			}
		}

		return $result;
	}

	/**
	 * Filter an individual list item according to its expected format.
	 *
	 * @param string $item   Raw trimmed item.
	 * @param string $filter Filter type.
	 * @return string Empty string if invalid.
	 */
	private static function filter_item( $item, $filter ) {
		if ( '' === $item ) {
			return '';
		}

		switch ( $filter ) {
			case 'param':
				return preg_match( '/^[A-Za-z0-9_\-.]+$/', $item ) ? $item : '';

			case 'handle':
				return preg_match( '/^[A-Za-z0-9_\-.:]+$/', $item ) ? $item : '';

			case 'cookie':
				return preg_match( '/^[A-Za-z0-9_\-.%\[\]]+$/', $item ) ? $item : '';

			case 'user_agent':
				return preg_match( '/^[A-Za-z0-9 _\-.\/();:+,]+$/', $item ) ? $item : '';

			case 'origin':
				if ( 1 !== preg_match( '#^https?://#i', $item ) ) {
					return '';
				}
				$url = esc_url_raw( $item );
				if ( '' === $url ) {
					return '';
				}
				$parts = wp_parse_url( $url );
				if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
					return '';
				}
				$host = strtolower( (string) $parts['host'] );
				// Reject bare asset filenames accidentally coerced into hostnames (e.g. http://vazirmatn-regular.woff2).
				if ( 1 === preg_match( '/\.(?:woff2?|ttf|eot|otf|css|js|png|jpe?g|webp|avif|svg|gif)$/i', $host ) ) {
					return '';
				}
				return strtolower( $parts['scheme'] . '://' . $host );

			case 'uri':
				if ( '/' !== $item[0] || preg_match( '/[\s#]/u', $item ) ) {
					return '';
				}
				return $item;

			case 'asset':
			case 'snippet':
			case 'selector':
			default:
				return sanitize_text_field( $item );
		}
	}
}
