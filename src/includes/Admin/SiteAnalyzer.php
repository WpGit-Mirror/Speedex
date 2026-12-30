<?php
/**
 * Smart site analyzer providing environment checks and optional advanced PageSpeed-style HTML inspection.
 *
 * @package Speedex
 */

namespace Speedex\Admin;

use Speedex\Server\ServerDetector;
use Speedex\Settings;
use Speedex\Tools\ObjectCacheStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Inspects server environment and optionally fetches live pages to recommend safe optimizations and exclusions.
 */
final class SiteAnalyzer {

	/**
	 * Transient key storing the latest recommended settings payload for one-click Apply.
	 */
	const RECOMMENDATION_OPTION = 'speedex_last_recommendations';

	/**
	 * Run site analysis in standard or advanced (live page HTML + PageSpeed criteria) mode.
	 *
	 * @param Settings $settings Plugin settings.
	 * @param bool     $advanced Whether to fetch live pages and populate exclusions.
	 * @return array<string, mixed> Analysis report with 'findings', 'recommendations', and 'advanced'.
	 */
	public function analyze( Settings $settings, $advanced = false ) {
		$server_detector = new ServerDetector();
		$env             = $server_detector->get_environment_info();
		$oc              = ( new ObjectCacheStatus( $server_detector ) )->get_report();
		$conflicts       = ( new ConflictNotice() )->detect_conflicts();

		$findings        = array();
		$recommendations = array(
			'page_cache'             => true,
			'server_mode'            => in_array( $env['server_key'], array( 'litespeed', 'apache', 'nginx' ), true ) ? $env['server_key'] : 'auto',
			'browser_cache'          => true,
			'compression'            => true,
			'cache_mobile'           => true,
			'cache_preload'          => true,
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
			'disable_emojis'             => true,
			'disable_embeds'         => true,
			'remove_jquery_migrate'  => true,
			'hide_wp_version'        => true,
			'remove_rsd_link'        => true,
			'remove_shortlink'       => true,
			'disable_self_pingbacks' => true,
			'heartbeat_admin'        => 'reduce',
			'heartbeat_frontend'     => 'disable',
		);

		$findings[] = sprintf(
			/* translators: 1: web server, 2: PHP version. */
			__( 'Detected server: %1$s | PHP %2$s', 'speedex' ),
			$env['server_label'],
			$env['php_version']
		);

		if ( 'none' !== $oc['recommended'] && empty( $oc['dropin_active'] ) ) {
			$findings[] = sprintf(
				/* translators: %s: object cache backend name. */
				__( 'Object Cache available (%s) — enabling a persistent object cache drop-in can reduce DB queries.', 'speedex' ),
				strtoupper( (string) $oc['recommended'] )
			);
		}

		if ( ! empty( $conflicts ) ) {
			$findings[] = sprintf(
				/* translators: %s: comma-separated conflicting plugin names. */
				__( 'Conflict warning: %s is active alongside Speedex.', 'speedex' ),
				implode( ', ', $conflicts )
			);
		}

		if ( $advanced && function_exists( 'home_url' ) && function_exists( 'wp_remote_get' ) ) {
			$page_analysis = $this->analyze_live_html( $this->fetch_page_html( home_url( '/' ) ), home_url( '/' ) );
			if ( ! empty( $page_analysis['findings'] ) ) {
				$findings = array_merge( $findings, $page_analysis['findings'] );
			}
			foreach ( $page_analysis['recommendations'] as $k => $v ) {
				$recommendations[ $k ] = $v;
			}
		}

		$clean_recs = Settings::sanitize( array_merge( $settings->all(), $recommendations ) );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECOMMENDATION_OPTION, $clean_recs, false );
		}

		return array(
			'advanced'        => (bool) $advanced,
			'findings'        => $findings,
			'recommendations' => $clean_recs,
		);
	}

	/**
	 * Analyze a raw HTML document against PageSpeed Insights / Core Web Vitals criteria.
	 * Pure method suitable for standalone unit testing.
	 *
	 * @param string $html     HTML response body.
	 * @param string $site_url Canonical site URL used to classify external origins.
	 * @return array<string, mixed>
	 */
	public function analyze_live_html( $html, $site_url ) {
		$findings        = array();
		$recommendations = array();
		$html            = (string) $html;

		if ( '' === trim( $html ) ) {
			return array(
				'findings'        => array( __( 'Could not fetch homepage HTML for advanced inspection.', 'speedex' ) ),
				'recommendations' => array(),
			);
		}

		$site_host = strtolower( (string) wp_parse_url( $site_url, PHP_URL_HOST ) );

		// 1. Detect above-the-fold images (logo / hero / first 2 images) to exclude from lazy loading.
		$lazy_excludes = array();
		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $img_matches ) ) {
			$missing_dims = 0;
			$checked      = 0;
			foreach ( $img_matches[0] as $idx => $img_tag ) {
				++$checked;
				if ( ! preg_match( '/\bwidth\s*=/i', $img_tag ) || ! preg_match( '/\bheight\s*=/i', $img_tag ) ) {
					++$missing_dims;
				}
				if ( $idx < 3 && preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $img_tag, $src_match ) ) {
					$path = (string) wp_parse_url( $src_match[1], PHP_URL_PATH );
					$base = basename( $path );
					if ( '' !== $base && false === strpos( $base, 'data:' ) ) {
						$lazy_excludes[] = $base;
					}
				}
			}
			if ( $missing_dims > 0 ) {
				$findings[]                                = sprintf(
					/* translators: 1: images missing width/height, 2: total images. */
					__( 'CLS risk: %1$d of %2$d images are missing explicit width/height attributes.', 'speedex' ),
					$missing_dims,
					$checked
				);
				$recommendations['add_missing_dimensions'] = true;
			}
			if ( ! empty( $lazy_excludes ) ) {
				$recommendations['lazy_load_exclude'] = array_values( array_unique( $lazy_excludes ) );
				$findings[]                           = sprintf(
					/* translators: %d: number of detected above-the-fold images. */
					__( 'LCP protection: %d above-the-fold image(s) added to Lazy Load exclusions.', 'speedex' ),
					count( $recommendations['lazy_load_exclude'] )
				);
			}
		}

		// 2. Detect actual fetched external origins (skip metadata/profile/canonical links) for Preconnect / DNS Prefetch.
		$external_origins = array();
		$skip_hosts       = array( 'gmpg.org', 'api.w.org', 'schema.org', 'www.w3.org', 'w3.org', 'purl.org', 'ogp.me' );
		if ( preg_match_all( '/<(?:link|script)\b[^>]+(?:href|src)=["\'](https?:\/\/[^"\']+)["\']/i', $html, $ext_matches ) ) {
			foreach ( $ext_matches[0] as $i => $full_tag ) {
				if ( 1 === preg_match( '/\brel=["\'](?:profile|canonical|alternate|shortlink|pingback|edituri|wlwmanifest)["\']/i', $full_tag ) ) {
					continue;
				}
				$url  = $ext_matches[1][ $i ];
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( '' !== $host && $host !== $site_host && ! in_array( $host, $skip_hosts, true ) ) {
					$scheme                                        = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
					$external_origins[ $scheme . '://' . $host ] = true;
				}
			}
		}

		$origins = array_slice( array_keys( $external_origins ), 0, 6 );
		if ( ! empty( $origins ) ) {
			$preconnect = array_slice( $origins, 0, 3 );
			$prefetch   = array_slice( $origins, 3, 3 );

			$recommendations['preconnect_domains'] = $preconnect;
			if ( ! empty( $prefetch ) ) {
				$recommendations['dns_prefetch_domains'] = $prefetch;
			}
			$findings[] = sprintf(
				/* translators: %d: number of third-party origins found. */
				__( 'Found %d external origin(s) and prepared Preconnect / DNS Prefetch hints.', 'speedex' ),
				count( $origins )
			);
		}

		// 3. Detect render-blocking scripts, third-party analytics/tag managers & Google Fonts.
		if ( false !== stripos( $html, 'fonts.googleapis.com' ) || false !== stripos( $html, '.woff2' ) || false !== stripos( $html, '.ttf' ) ) {
			$findings[]                                    = __( 'Web fonts / icon fonts detected — font-display: swap recommended to prevent invisible text and CLS shifts.', 'speedex' );
			$recommendations['font_display_swap']          = true;
			$recommendations['font_display_swap_external'] = true;
		}

		$third_party_heavy = array( 'googletagmanager.com', 'google-analytics.com', 'connect.facebook.net', 'clarity.ms', 'hotjar.com' );
		foreach ( $third_party_heavy as $tp_host ) {
			if ( false !== stripos( $html, $tp_host ) ) {
				$findings[]                  = sprintf(
					/* translators: %s: third-party script domain. */
					__( 'Heavy third-party script detected (%s) — Delay JavaScript Until Interaction recommended to cut TBT.', 'speedex' ),
					$tp_host
				);
				$recommendations['delay_js']                 = true;
				$recommendations['remove_unused_preconnect'] = true;
				break;
			}
		}

		if ( 1 === preg_match( '/background(?:-image)?\s*:\s*url\(["\']?[^"\')\s]+\.(?:avif|webp|jpe?g|png)/i', $html ) ) {
			$findings[]                    = __( 'Hero CSS background image detected — LCP preload hint (fetchpriority="high") recommended.', 'speedex' );
			$recommendations['perf_hints'] = true;
		}

		$critical_js = array();
		$candidates  = array( 'jquery.min.js', 'jquery-core', 'jquery-migrate', 'elementor-frontend-js-before', 'wc-add-to-cart' );
		foreach ( $candidates as $token ) {
			if ( false !== stripos( $html, $token ) ) {
				$critical_js[] = $token;
			}
		}
		if ( ! empty( $critical_js ) ) {
			$recommendations['defer_js_exclude'] = $critical_js;
			$recommendations['delay_js_exclude'] = $critical_js;
			$findings[]                          = sprintf(
				/* translators: %d: count of critical scripts protected. */
				__( 'Protected %d critical script(s) in Defer/Delay exclusions.', 'speedex' ),
				count( $critical_js )
			);
		}

		// 4. Detect heavy stylesheet count -> advise only (never auto-enable RUCSS without Critical CSS to avoid CLS).
		if ( preg_match_all( '/<link\b[^>]*rel=["\']stylesheet["\']/i', $html, $css_matches ) ) {
			$css_count = count( $css_matches[0] );
			if ( $css_count >= 5 ) {
				$findings[] = sprintf(
					/* translators: %d: number of stylesheets detected. */
					__( 'Render-blocking CSS: %d stylesheets found — Remove Unused CSS (On Interaction) recommended.', 'speedex' ),
					$css_count
				);
			}
		}

		// 5. Detect YouTube embeds -> recommend facade.
		if ( false !== stripos( $html, 'youtube.com/embed' ) || false !== stripos( $html, 'youtu.be' ) ) {
			$findings[]                        = __( 'YouTube embed detected — YouTube Facade recommended to cut initial JS payload.', 'speedex' );
			$recommendations['youtube_facade'] = true;
		}

		// 6. DOM size advisory.
		$dom_nodes = substr_count( $html, '<div' ) + substr_count( $html, '<span' ) + substr_count( $html, '<li' ) + substr_count( $html, '<a ' );
		if ( $dom_nodes > 1200 ) {
			$findings[] = sprintf(
				/* translators: %d: approximate DOM element count. */
				__( 'Large DOM warning (~%d common nodes): reducing page builder wrappers can improve INP/TBT.', 'speedex' ),
				$dom_nodes
			);
		}

		return array(
			'findings'        => $findings,
			'recommendations' => $recommendations,
		);
	}

	/**
	 * Fetch live page HTML bypassing Speedex cache using WordPress HTTP API.
	 *
	 * @param string $url Target page URL.
	 * @return string
	 */
	private function fetch_page_html( $url ) {
		$target   = function_exists( 'add_query_arg' ) ? add_query_arg( 'nospeedex', '1', $url ) : $url;
		$response = wp_remote_get(
			$target,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return '';
		}

		return 200 === (int) wp_remote_retrieve_response_code( $response )
			? (string) wp_remote_retrieve_body( $response )
			: '';
	}
}
