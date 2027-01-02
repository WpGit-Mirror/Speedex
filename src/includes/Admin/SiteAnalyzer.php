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

		$server_mode = in_array( $env['server_key'], array( 'litespeed', 'apache', 'nginx' ), true ) ? $env['server_key'] : 'auto';
		$findings    = array();
		$reasons     = array();

		// Core baseline settings tailored to the detected web server.
		$recommendations = array(
			'page_cache'                 => true,
			'server_mode'                => $server_mode,
			'browser_cache'              => true,
			'compression'                => true,
			'cache_mobile'               => true,
			'cache_preload'              => true,
			'minify_html'                => true,
			'minify_css'                 => true,
			'minify_js'                  => true,
			'defer_js'                   => true,
			'lazy_load_images'           => true,
			'lazy_load_iframes'          => true,
			'perf_hints'                 => true,
			'add_missing_dimensions'     => true,
			'font_display_swap'          => true,
			'font_display_swap_external' => true,
			'remove_unused_preconnect'   => true,
			'disable_emojis'             => true,
			'disable_embeds'             => true,
			'remove_jquery_migrate'      => true,
			'hide_wp_version'            => true,
			'remove_rsd_link'            => true,
			'remove_shortlink'           => true,
			'disable_self_pingbacks'     => true,
			'heartbeat_admin'            => 'reduce',
			'heartbeat_frontend'         => 'disable',
		);

		if ( ! $advanced ) {
			$recommendations['youtube_facade'] = true;
		}

		// WooCommerce-specific recommendations only when WooCommerce is active.
		if ( class_exists( '\\WooCommerce' ) ) {
			$recommendations['woo_disable_scripts']        = true;
			$recommendations['woo_disable_cart_fragments'] = true;
			$reasons['woo_disable_scripts']                = __( 'WooCommerce detected — unload shop assets outside shop pages.', 'speedex' );
			$reasons['woo_disable_cart_fragments']         = __( 'WooCommerce detected — disable cart fragments on non-cart pages.', 'speedex' );
			$findings[]                                    = __( 'WooCommerce detected — store-specific asset rules included.', 'speedex' );
		}

		$findings[] = sprintf(
			/* translators: 1: web server, 2: PHP version. */
			__( 'Detected server: %1$s | PHP %2$s', 'speedex' ),
			$env['server_label'],
			$env['php_version']
		);

		// Report local WebP / AVIF encoding support (Imagick or GD).
		if ( class_exists( '\\Speedex\\Media\\ImageConverter' ) ) {
			$converter = new \Speedex\Media\ImageConverter( $settings );
			$webp_ok   = $converter->supports_format( 'webp' );
			$avif_ok   = $converter->supports_format( 'avif' );
			$findings[] = sprintf(
				/* translators: 1: WebP status, 2: AVIF status. */
				__( 'Image encoding support: WebP (%1$s) | AVIF (%2$s)', 'speedex' ),
				$webp_ok ? __( 'Supported', 'speedex' ) : __( 'Unavailable', 'speedex' ),
				$avif_ok ? __( 'Supported', 'speedex' ) : __( 'Unavailable', 'speedex' )
			);
		}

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
			$scan_urls   = $this->get_scan_urls();
			$scanned_cnt = 0;
			$scanned_lbl = array();
			$scan_errors = array();
			$started_at  = microtime( true );
			$is_first    = true;

			foreach ( $scan_urls as $label => $url ) {
				if ( ! $is_first && ( microtime( true ) - $started_at ) >= 25.0 ) {
					break;
				}
				$timeout     = $is_first ? 12 : 8;
				$is_first    = false;
				$fetch_error = '';
				$html        = $this->fetch_page_html( $url, $timeout, $fetch_error );
				if ( '' === trim( $html ) ) {
					if ( '' !== $fetch_error ) {
						$scan_errors[] = (string) $label . ': ' . $fetch_error;
					}
					continue;
				}
				++$scanned_cnt;
				$scanned_lbl[] = (string) $label;
				$page_analysis = $this->analyze_live_html( $html, $url );

				if ( ! empty( $page_analysis['findings'] ) ) {
					$findings = array_merge( $findings, $page_analysis['findings'] );
				}
				if ( ! empty( $page_analysis['reasons'] ) && is_array( $page_analysis['reasons'] ) ) {
					$reasons = array_merge( $reasons, $page_analysis['reasons'] );
				}
				foreach ( $page_analysis['recommendations'] as $k => $v ) {
					if ( is_array( $v ) && in_array( $k, array( 'lazy_load_exclude', 'preconnect_domains', 'dns_prefetch_domains', 'defer_js_exclude', 'delay_js_exclude', 'rucss_exclude' ), true ) ) {
						$base                  = isset( $recommendations[ $k ] ) && is_array( $recommendations[ $k ] )
							? $recommendations[ $k ]
							: ( is_array( $settings->get( $k, array() ) ) ? $settings->get( $k, array() ) : array() );
						$recommendations[ $k ] = array_values( array_unique( array_merge( $base, $v ) ) );
					} else {
						$recommendations[ $k ] = $v;
					}
				}
			}

			$findings = array_values( array_unique( $findings ) );
			if ( $scanned_cnt > 0 ) {
				array_unshift(
					$findings,
					sprintf(
						/* translators: 1: number of scanned pages, 2: comma-separated page types. */
						__( 'Advanced multi-page scan completed: %1$d page(s) inspected (%2$s).', 'speedex' ),
						$scanned_cnt,
						implode( ', ', $scanned_lbl )
					)
				);
			} else {
				$reason_text = ! empty( $scan_errors ) ? implode( ' | ', array_slice( $scan_errors, 0, 2 ) ) : __( 'Empty response or loopback blocked.', 'speedex' );
				array_unshift(
					$findings,
					sprintf(
						/* translators: %s: failure detail. */
						__( 'Advanced page scan could not fetch live HTML (%s). Only server-level baseline recommendations were generated.', 'speedex' ),
						$reason_text
					)
				);
			}
		}

		$clean_recs = Settings::sanitize( array_merge( $settings->all(), $recommendations ) );
		if ( function_exists( 'update_option' ) ) {
			update_option( self::RECOMMENDATION_OPTION, $clean_recs, false );
		}

		$breakdown = $this->build_comparison_breakdown( $settings->all(), $recommendations, $reasons );

		return array(
			'advanced'          => (bool) $advanced,
			'findings'          => $findings,
			'recommendations'   => $clean_recs,
			'active_items'      => $breakdown['active_items'],
			'recommended_items' => $breakdown['recommended_items'],
			'stats'             => array(
				'total'    => count( $breakdown['active_items'] ) + count( $breakdown['recommended_items'] ),
				'active'   => count( $breakdown['active_items'] ),
				'missing'  => count( $breakdown['recommended_items'] ),
				'advanced' => (bool) $advanced,
			),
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

		// 2. Detect actual fetched external origins (skip metadata/profile/canonical links, bare asset filenames, and delayed analytics).
		$external_origins = array();
		$skip_hosts       = array(
			'gmpg.org',
			'api.w.org',
			'schema.org',
			'www.w3.org',
			'w3.org',
			'purl.org',
			'ogp.me',
			'www.googletagmanager.com',
			'googletagmanager.com',
			'www.google-analytics.com',
			'google-analytics.com',
			'accounts.google.com',
			'connect.facebook.net',
			'clarity.ms',
			'hotjar.com',
		);
		if ( preg_match_all( '/<(?:link|script)\b[^>]+(?:href|src)=["\'](https?:\/\/[^"\']+)["\']/i', $html, $ext_matches ) ) {
			foreach ( $ext_matches[0] as $i => $full_tag ) {
				if ( 1 === preg_match( '/\brel=["\'](?:profile|canonical|alternate|shortlink|pingback|edituri|wlwmanifest)["\']/i', $full_tag ) ) {
					continue;
				}
				$url  = $ext_matches[1][ $i ];
				$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				if ( 1 === preg_match( '/\.(?:woff2?|ttf|eot|otf|css|js|png|jpe?g|webp|avif|svg|gif)$/i', $host ) ) {
					continue;
				}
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

		$third_party_heavy = array(
			'googletagmanager.com',
			'google-analytics.com',
			'connect.facebook.net',
			'clarity.ms',
			'hotjar.com',
			'crisp.chat',
			'tawk.to',
			'intercom.io',
			'accounts.google.com/gsi',
			'googlesyndication.com',
			'tiktok.com',
			'mc.yandex.ru',
		);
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
		$candidates  = array(
			'jquery.min.js',
			'jquery-core',
			'jquery-migrate',
			'jquery-ui-core',
			'i18n.min.js',
			'wp-i18n',
			'wp-i18n-js-after',
			'hooks.min.js',
			'wp-hooks',
			'elementor-frontend-js-before',
			'elementor-pro-frontend-js-before',
			'elementor/assets/js/webpack.runtime.min.js',
			'elementor/assets/js/frontend-modules.min.js',
			'elementor/assets/js/frontend.min.js',
			'elementor-pro/assets/js/frontend.min.js',
			'elementor-pro/assets/js/elements-handlers.min.js',
			'jquery.smartmenus.min.js',
			'ekit-menu',
			'ekit-core',
			'ekit-nav-menu',
			'ekit-back-to-top',
			'advanced-slider.js',
			'back-to-top.js',
			'elementskit/widgets/init/assets/js/widgets/core.js',
			'elementskit-lite/widgets/init/assets/js/widgets/core.js',
			'elementskit-wrapper',
			'bdt-uikit',
			'element-pack-helper',
			'ep-animated-heading',
			'typed.min.js',
			'morphext.min.js',
			'SplitText.min.js',
			'gsap',
			'swiper',
			'imagesloaded',
			'e-sticky',
			'wc-add-to-cart',
		);
		foreach ( $candidates as $token ) {
			if ( false !== stripos( $html, $token ) ) {
				$critical_js[] = $token;
			}
		}

		$defer_js = $critical_js;

		// Layer 2: Structural inline dependency detection (<script id="HANDLE-js-before|after|extra">).
		// Protects against ReferenceError in defer_js WITHOUT blocking analytics/tracking scripts from delay_js.
		$tracking_skip = array( 'gtag', 'ga4', 'google_gtag', 'googlesitekit', 'analytics', 'gtm', 'fbq', 'pixel', 'clarity', 'hotjar', 'crisp', 'tawk', 'intercom', 'yandex', 'adsense' );
		if ( preg_match_all( '/<script\b[^>]*\bid=["\']([a-z0-9\-_]+)-js-(?:before|after|extra)["\']/i', $html, $inline_matches ) ) {
			foreach ( array_unique( $inline_matches[1] ) as $handle ) {
				$handle = strtolower( trim( (string) $handle ) );
				if ( '' === $handle || strlen( $handle ) < 3 ) {
					continue;
				}
				$is_tracking = false;
				foreach ( $tracking_skip as $tk ) {
					if ( false !== strpos( $handle, $tk ) ) {
						$is_tracking = true;
						break;
					}
				}
				if ( ! $is_tracking ) {
					$defer_js[] = $handle;
				}
			}
		}

		// Layer 3: Generic interactive UI/slider/animation script pattern detection (works for custom/private JS).
		$ui_patterns = array( 'swiper', 'slick', 'owl', 'splide', 'carousel', 'slider', 'typed', 'gsap', 'splittext', 'morphext', 'animated-heading', 'back-to-top', 'smartmenus', 'mega-menu', 'sticky', 'imagesloaded', 'stylish-list', 'accordion', 'collapse-tab', 'tabs-handler', 'alpinejs', 'frontend-handlers' );
		if ( preg_match_all( '/<script\b[^>]+src=["\']([^"\']+\.js)(?:\?[^"\']*)?["\']/i', $html, $src_matches ) ) {
			foreach ( array_unique( $src_matches[1] ) as $script_src ) {
				$lower_src = strtolower( (string) $script_src );
				foreach ( $ui_patterns as $pattern ) {
					if ( false !== strpos( $lower_src, $pattern ) ) {
						$base = basename( (string) wp_parse_url( $script_src, PHP_URL_PATH ) );
						if ( '' !== $base ) {
							$critical_js[] = $base;
							$defer_js[]    = $base;
						}
						break;
					}
				}
			}
		}

		$critical_js = array_values( array_unique( $critical_js ) );
		$defer_js    = array_values( array_unique( $defer_js ) );
		if ( ! empty( $defer_js ) ) {
			$recommendations['defer_js_exclude'] = $defer_js;
		}
		if ( ! empty( $critical_js ) ) {
			$recommendations['delay_js_exclude'] = $critical_js;
			$findings[]                          = sprintf(
				/* translators: %d: count of critical scripts protected. */
				__( 'Protected %d critical script(s) in Defer/Delay exclusions.', 'speedex' ),
				count( $critical_js )
			);
		}

		// 4. Detect heavy stylesheet count -> advise only, and protect critical UI/nav/widget stylesheets in rucss_exclude.
		if ( preg_match_all( '/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i', $html, $css_matches ) ) {
			$css_count        = count( $css_matches[0] );
			$css_ui_patterns  = array( 'stylish-list', 'nav-menu', 'mega-menu', 'header', 'menu', 'back-to-top', 'swiper', 'advanced-slider', 'slick', 'owl', 'carousel', 'slider' );
			$critical_css_exc = array();
			foreach ( $css_matches[0] as $css_tag ) {
				if ( preg_match( '/\bhref=["\']([^"\']+\.css)(?:\?[^"\']*)?["\']/i', $css_tag, $href_match ) ) {
					$lower_href = strtolower( (string) $href_match[1] );
					foreach ( $css_ui_patterns as $css_pat ) {
						if ( false !== strpos( $lower_href, $css_pat ) ) {
							$css_base = basename( (string) wp_parse_url( $href_match[1], PHP_URL_PATH ) );
							if ( '' !== $css_base ) {
								$critical_css_exc[] = $css_base;
							}
							break;
						}
					}
				}
			}
			if ( ! empty( $critical_css_exc ) ) {
				$recommendations['rucss_exclude'] = array_values( array_unique( $critical_css_exc ) );
			}
			if ( $css_count >= 5 ) {
				$recommendations['rucss']          = true;
				$recommendations['rucss_behavior'] = 'async';
				$findings[]                        = sprintf(
					/* translators: %d: number of stylesheets detected. */
					__( 'Render-blocking CSS: %d stylesheets found — Remove Unused CSS (Async mode) recommended with protected layout CSS.', 'speedex' ),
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
	 * Split recommended settings into already-active items and items needing activation/update.
	 *
	 * @param array<string, mixed>  $current         Current saved settings.
	 * @param array<string, mixed>  $recommendations Recommended target values.
	 * @param array<string, string> $reasons         Optional per-key explanations.
	 * @return array<string, array<int, array<string, string>>>
	 */
	private function build_comparison_breakdown( array $current, array $recommendations, array $reasons ) {
		$labels = $this->get_setting_labels();
		$active = array();
		$needed = array();

		foreach ( $recommendations as $key => $target ) {
			$label     = isset( $labels[ $key ] ) ? $labels[ $key ] : $key;
			$cur_val   = isset( $current[ $key ] ) ? $current[ $key ] : null;
			$is_synced = false;

			if ( is_bool( $target ) ) {
				$is_synced = ( (bool) $cur_val === $target );
				$val_text  = $target ? __( 'Enabled', 'speedex' ) : __( 'Disabled', 'speedex' );
			} elseif ( is_array( $target ) ) {
				$cur_arr   = is_array( $cur_val ) ? array_values( array_unique( array_map( 'strval', $cur_val ) ) ) : array();
				$tgt_arr   = array_values( array_unique( array_map( 'strval', $target ) ) );
				$missing   = array_diff( $tgt_arr, $cur_arr );
				$is_synced = empty( $missing );
				$val_text  = implode( ', ', $tgt_arr );
			} else {
				$is_synced = ( (string) $cur_val === (string) $target );
				$val_text  = (string) $target;
			}

			$item = array(
				'key'    => (string) $key,
				'label'  => (string) $label,
				'value'  => $val_text,
				'reason' => isset( $reasons[ $key ] ) ? (string) $reasons[ $key ] : '',
			);

			if ( $is_synced ) {
				$active[] = $item;
			} else {
				$needed[] = $item;
			}
		}

		return array(
			'active_items'      => $active,
			'recommended_items' => $needed,
		);
	}

	/**
	 * Human-readable labels for settings reported by SiteAnalyzer.
	 *
	 * @return array<string, string>
	 */
	private function get_setting_labels() {
		return array(
			'page_cache'                 => __( 'Page Cache', 'speedex' ),
			'server_mode'                => __( 'Web Server Mode', 'speedex' ),
			'browser_cache'              => __( 'Browser Cache', 'speedex' ),
			'compression'                => __( 'Gzip / Brotli Compression', 'speedex' ),
			'cache_mobile'               => __( 'Separate Mobile Cache', 'speedex' ),
			'cache_preload'              => __( 'Cache Preload', 'speedex' ),
			'minify_html'                => __( 'Minify HTML', 'speedex' ),
			'minify_css'                 => __( 'Minify CSS', 'speedex' ),
			'rucss'                      => __( 'Remove Unused CSS (RUCSS)', 'speedex' ),
			'rucss_behavior'             => __( 'Unused CSS Mode', 'speedex' ),
			'minify_js'                  => __( 'Minify JavaScript', 'speedex' ),
			'defer_js'                   => __( 'Defer JavaScript', 'speedex' ),
			'delay_js'                   => __( 'Delay JavaScript', 'speedex' ),
			'lazy_load_images'           => __( 'Lazy Load Images', 'speedex' ),
			'lazy_load_iframes'          => __( 'Lazy Load Iframes', 'speedex' ),
			'youtube_facade'             => __( 'YouTube Facade', 'speedex' ),
			'perf_hints'                 => __( 'Performance Hints (LCP)', 'speedex' ),
			'add_missing_dimensions'     => __( 'Add Missing Dimensions (CLS)', 'speedex' ),
			'font_display_swap'          => __( 'Font Display Swap', 'speedex' ),
			'font_display_swap_external' => __( 'Force Swap in Local Font Stylesheets', 'speedex' ),
			'remove_unused_preconnect'   => __( 'Remove Unused Preconnect Hints', 'speedex' ),
			'disable_emojis'             => __( 'Disable Emojis', 'speedex' ),
			'disable_embeds'             => __( 'Disable Embeds', 'speedex' ),
			'remove_jquery_migrate'      => __( 'Remove jQuery Migrate', 'speedex' ),
			'hide_wp_version'            => __( 'Hide WordPress Version', 'speedex' ),
			'remove_rsd_link'            => __( 'Remove RSD Link', 'speedex' ),
			'remove_shortlink'           => __( 'Remove Shortlink', 'speedex' ),
			'disable_self_pingbacks'     => __( 'Disable Self-Pingbacks', 'speedex' ),
			'heartbeat_admin'            => __( 'Heartbeat (Dashboard)', 'speedex' ),
			'heartbeat_frontend'         => __( 'Heartbeat (Frontend)', 'speedex' ),
			'woo_disable_scripts'        => __( 'Load Shop Assets Only on Shop Pages', 'speedex' ),
			'woo_disable_cart_fragments' => __( 'Disable WooCommerce Cart Fragments', 'speedex' ),
			'lazy_load_exclude'          => __( 'Lazy Load Exclusions', 'speedex' ),
			'preconnect_domains'         => __( 'Preconnect Domains', 'speedex' ),
			'dns_prefetch_domains'       => __( 'DNS Prefetch Domains', 'speedex' ),
			'defer_js_exclude'           => __( 'Defer JavaScript Exclusions', 'speedex' ),
			'delay_js_exclude'           => __( 'Delay JavaScript Exclusions', 'speedex' ),
			'rucss_exclude'              => __( 'Excluded Stylesheets (RUCSS)', 'speedex' ),
		);
	}

	/**
	 * Collect representative public URLs for multi-page advanced scanning:
	 * Homepage + 1 latest post + 1 page + 1 published item from EVERY public custom post type.
	 *
	 * @return array<string, string> Map of label => URL (capped at 8 to stay fast).
	 */
	private function get_scan_urls() {
		$urls = array();
		if ( function_exists( 'home_url' ) ) {
			$urls['home'] = home_url( '/' );
		}

		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'get_permalink' ) ) {
			return $urls;
		}

		$post_types = array( 'post', 'page' );
		if ( function_exists( 'get_post_types' ) ) {
			$cpts = get_post_types(
				array(
					'public'   => true,
					'_builtin' => false,
				),
				'names'
			);
			if ( is_array( $cpts ) ) {
				foreach ( $cpts as $cpt ) {
					if ( 'attachment' !== $cpt && ! in_array( $cpt, $post_types, true ) ) {
						$post_types[] = $cpt;
					}
				}
			}
		}

		foreach ( $post_types as $pt ) {
			if ( count( $urls ) >= 8 ) {
				break;
			}
			$items = get_posts(
				array(
					'post_type'              => $pt,
					'post_status'            => 'publish',
					'posts_per_page'         => 1,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			);
			if ( ! empty( $items[0] ) ) {
				$link = get_permalink( (int) $items[0] );
				if ( is_string( $link ) && '' !== $link && ! in_array( $link, $urls, true ) ) {
					$urls[ $pt ] = $link;
				}
			}
		}

		return $urls;
	}

	/**
	 * Fetch live page HTML bypassing Speedex cache using WordPress HTTP API.
	 *
	 * @param string $url     Target page URL.
	 * @param int    $timeout Request timeout in seconds.
	 * @param string $error   Optional error message populated on failure.
	 * @return string
	 */
	private function fetch_page_html( $url, $timeout = 10, &$error = '' ) {
		$target    = function_exists( 'add_query_arg' ) ? add_query_arg( 'nospeedex', '1', $url ) : $url;
		$sslverify = function_exists( 'apply_filters' ) ? (bool) apply_filters( 'speedex_local_ssl_verify', false ) : false;
		$response  = wp_remote_get(
			$target,
			array(
				'timeout'     => max( 4, (int) $timeout ),
				'redirection' => 3,
				'sslverify'   => $sslverify,
				'user-agent'  => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36 SpeedexAnalyzer',
				'headers'     => array(
					'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$error = $response->get_error_message();
			return '';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$error = sprintf( 'HTTP %d', $code );
			return '';
		}

		return (string) wp_remote_retrieve_body( $response );
	}
}
