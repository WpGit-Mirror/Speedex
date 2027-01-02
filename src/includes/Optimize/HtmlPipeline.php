<?php
/**
 * Runtime HTML optimization pipeline applying all enabled Core Web Vitals modules.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

use Speedex\Media\CdnAndModernImages;
use Speedex\Media\ClsOptimizer;
use Speedex\Media\LazyLoad;
use Speedex\Media\LcpOptimizer;
use Speedex\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transforms full front-end HTML documents according to enabled Speedex settings.
 */
final class HtmlPipeline {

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
	 * Check whether optimization should be bypassed for the current request.
	 *
	 * @return bool
	 */
	public function is_bypassed() {
		if ( defined( 'SPEEDEX_DISABLE' ) && SPEEDEX_DISABLE ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only troubleshooting bypass parameter.
		if ( isset( $_GET['nospeedex'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['nospeedex'] ) ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Optimize a rendered HTML document using all enabled Speedex modules.
	 *
	 * @param string $html Full HTML response body.
	 * @return string
	 */
	public function process( $html ) {
		if ( $this->is_bypassed() || '' === trim( (string) $html ) ) {
			return $html;
		}

		if ( false === stripos( $html, '<html' ) || false === stripos( $html, '</body>' ) ) {
			return $html;
		}

		$html         = $this->apply_fonts_and_hints( $html );
		$html         = $this->apply_media_optimizations( $html );
		$html         = $this->apply_css_and_js_optimizations( $html );

		if ( $this->settings->get( 'minify_html', false ) ) {
			$html = ( new Minify() )->minify_html( $html );
		}

		return $html;
	}

	/**
	 * Apply Google Fonts removal, font-display: swap, preconnect, and dns-prefetch hints.
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function apply_fonts_and_hints( $html ) {
		$fonts           = new FontsAndHints();
		$delay_js_active = (bool) $this->settings->get( 'delay_js', false );
		$remove_unused   = (bool) $this->settings->get( 'remove_unused_preconnect', false );

		if ( $this->settings->get( 'disable_google_fonts', false ) ) {
			$html = $fonts->strip_google_fonts( $html );
		}

		if ( $this->settings->get( 'font_display_swap', false ) ) {
			$html = $fonts->ensure_font_display_swap( $html );
		}

		if ( $this->settings->get( 'font_display_swap_external', false ) ) {
			$html = $fonts->ensure_font_display_swap_in_stylesheets( $html );
		}

		if ( $remove_unused ) {
			$html = $fonts->remove_unused_preconnect_hints( $html, $delay_js_active );
		}

		$preconnect    = (array) $this->settings->get( 'preconnect_domains', array() );
		$dns_prefetch  = (array) $this->settings->get( 'dns_prefetch_domains', array() );
		$preload_fonts = (array) $this->settings->get( 'preload_fonts', array() );

		if ( $remove_unused ) {
			$preconnect = $fonts->filter_preconnect_origins( $preconnect, $delay_js_active );
		}

		$hints = $fonts->build_resource_hints( $preconnect, $dns_prefetch, $preload_fonts );
		if ( ! empty( $hints ) ) {
			$html = $this->inject_into_head( $html, implode( "\n", $hints ) );
		}

		return $html;
	}

	/**
	 * Apply CLS dimensions, LCP boost/preload, Lazy Load, YouTube facade, WebP/AVIF, and CDN rewriting.
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function apply_media_optimizations( $html ) {
		$needs_lazy_js = false;

		if ( $this->settings->get( 'add_missing_dimensions', false ) ) {
			$cls  = new ClsOptimizer();
			$html = $cls->add_missing_image_dimensions( $html );
			$html = $cls->add_missing_iframe_dimensions( $html );
		}

		if ( $this->settings->get( 'perf_hints', false ) || $this->settings->get( 'product_gallery_lcp', false ) ) {
			$lcp = new LcpOptimizer();
			if ( $this->settings->get( 'product_gallery_lcp', false ) ) {
				$html = $lcp->boost_product_gallery( $html );
			}
			if ( $this->settings->get( 'perf_hints', false ) ) {
				$artifacts = new ArtifactCache();
				$page_key  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Hashed inside ArtifactCache::resolve_path().
				$lcp_img   = $artifacts->get_hints( $page_key );
				if ( ! is_array( $lcp_img ) || empty( $lcp_img['src'] ) ) {
					$lcp_img = $lcp->discover_lcp_image( $html );
					if ( is_array( $lcp_img ) && ! empty( $lcp_img['src'] ) ) {
						$artifacts->set_hints( $page_key, $lcp_img );
					}
				}
				if ( is_array( $lcp_img ) && ! empty( $lcp_img['src'] ) ) {
					$html = $lcp->boost_lcp_image( $html, (string) $lcp_img['src'] );
					$hint = $lcp->build_preload_hint( $lcp_img );
					if ( '' !== $hint ) {
						$html = $this->inject_into_head( $html, $hint );
					}
				} elseif ( 1 === preg_match( '/background(?:-image)?\s*:\s*url\(["\']?(https?:\/\/[^"\')\s]+\.(?:avif|webp|jpe?g|png)(?:\?[^"\')\s]*)?)["\']?\)/i', $html, $bg_match ) ) {
					// Preload above-the-fold CSS background hero images with fetchpriority="high" for faster LCP discovery.
					$bg_url = function_exists( 'esc_url' ) ? esc_url( $bg_match[1] ) : htmlspecialchars( $bg_match[1], ENT_QUOTES, 'UTF-8' );
					if ( '' !== $bg_url ) {
						$artifacts->set_hints( $page_key, array( 'src' => $bg_match[1] ) );
						$html = $this->inject_into_head( $html, '<link rel="preload" as="image" href="' . $bg_url . '" fetchpriority="high">' );
					}
				}
			}
		}

		$lazy          = new LazyLoad();
		$exclude_first = (int) $this->settings->get( 'lazy_load_exclude_first', 3 );
		$lazy_excludes = (array) $this->settings->get( 'lazy_load_exclude', array() );

		if ( $this->settings->get( 'lazy_load_images', false ) ) {
			$html          = $lazy->lazy_images( $html, $exclude_first, $lazy_excludes );
			$needs_lazy_js = true;
		}
		if ( $this->settings->get( 'lazy_load_iframes', false ) ) {
			$html          = $lazy->lazy_iframes( $html );
			$needs_lazy_js = true;
		}
		if ( $this->settings->get( 'youtube_facade', false ) ) {
			$html          = $lazy->apply_youtube_facade( $html );
			$needs_lazy_js = true;
		}
		if ( $this->settings->get( 'lazy_load_backgrounds', false ) ) {
			$html          = $lazy->lazy_backgrounds( $html );
			$needs_lazy_js = true;
		}

		if ( $this->settings->get( 'serve_webp_avif', false ) || $this->settings->get( 'cdn_enabled', false ) ) {
			$modern = new CdnAndModernImages();
			if ( $this->settings->get( 'serve_webp_avif', false ) ) {
				$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
				$html   = $modern->rewrite_modern_images( $html, $accept );
			}
			if ( $this->settings->get( 'cdn_enabled', false ) ) {
				$cdn_url = (string) $this->settings->get( 'cdn_url', '' );
				if ( '' !== $cdn_url && function_exists( 'home_url' ) ) {
					$html = $modern->rewrite_cdn_urls( $html, home_url(), $cdn_url );
				}
			}
		}

		if ( $needs_lazy_js && defined( 'SPEEDEX_URL' ) ) {
			$ver  = defined( 'SPEEDEX_VERSION' ) ? SPEEDEX_VERSION : '1.0.0';
			$src  = function_exists( 'esc_url' ) ? esc_url( SPEEDEX_URL . 'assets/js/lazyload.js?ver=' . rawurlencode( $ver ) ) : SPEEDEX_URL . 'assets/js/lazyload.js';
			$html = $this->inject_before_body_end( $html, '<script src="' . $src . '" defer data-no-optimize="1"></script>' ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Output-buffered lazy-load runtime.
		}

		return $html;
	}

	/**
	 * Apply RUCSS stylesheet deferral/removal, JS defer, and JS delay.
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function apply_css_and_js_optimizations( $html ) {
		$needs_delay_js = false;

		if ( $this->settings->get( 'rucss', false ) ) {
			$used_css = new UsedCss();
			$behavior = (string) $this->settings->get( 'rucss_behavior', 'async' );
			$excludes = (array) $this->settings->get( 'rucss_exclude', array() );

			// Without pre-inlined Critical CSS, delaying all stylesheets causes FOUC and Lighthouse SPEEDINDEX_OF_ZERO.
			// Automatically fall back to non-blocking 'async' preload so styles apply immediately after download.
			if ( 'delay' === $behavior ) {
				$behavior = 'async';
			}

			// Automatically protect core layout stylesheets (Elementor page/frontend/local CSS & theme style.css)
			// from async delivery to prevent massive FOUC / CLS spikes when no Critical CSS is pre-inlined.
			$layout_safe_excludes = array_merge(
				$excludes,
				array(
					'elementor/assets/css/frontend',
					'elementor/css/post-',
					'elementor/css/global',
					'elementor-pro/assets/css/frontend',
					'/css/local-',
					'/style.css',
					'/style.min.css',
					'global-styles',
					'swiper.min.css',
					'advanced-slider.css',
					'back-to-top.css',
				)
			);

			$updated = preg_replace_callback(
				'/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i',
				static function ( $match ) use ( $used_css, $behavior, $layout_safe_excludes ) {
					return $used_css->rewrite_stylesheet_tag( $match[0], $behavior, $layout_safe_excludes );
				},
				$html
			);
			if ( is_string( $updated ) ) {
				$html = $updated;
			}
		}

		$script_opt = new ScriptOptimizer();

		if ( $this->settings->get( 'defer_js', false ) ) {
			$defer_excludes = (array) $this->settings->get( 'defer_js_exclude', array() );

			// Never defer core runtime libraries when inline -before/-after scripts depend on them synchronously.
			// Inline scripts never wait for defer, which would throw ReferenceError (jQuery / wp is not defined).
			if ( false !== stripos( $html, 'jQuery' ) && ( false !== stripos( $html, '-js-before' ) || false !== stripos( $html, '-js-extra' ) ) ) {
				$defer_excludes[] = 'jquery.min.js';
				$defer_excludes[] = 'jquery-core';
				$defer_excludes[] = 'jquery-migrate';
			}
			if ( false !== stripos( $html, 'wp-i18n-js-after' ) || false !== stripos( $html, 'wp.i18n' ) ) {
				$defer_excludes[] = 'i18n.min.js';
				$defer_excludes[] = 'wp-i18n';
				$defer_excludes[] = 'hooks.min.js';
				$defer_excludes[] = 'wp-hooks';
			}
			$defer_excludes = array_values( array_unique( $defer_excludes ) );

			$deferred       = preg_replace_callback(
				'/<script\b[^>]*>.*?<\/script>/is',
				static function ( $match ) use ( $script_opt, $defer_excludes ) {
					return $script_opt->apply_defer( $match[0], $defer_excludes );
				},
				$html
			);
			if ( is_string( $deferred ) ) {
				$html = $deferred;
			}
		}

		if ( $this->settings->get( 'delay_js', false ) ) {
			$delay_excludes = (array) $this->settings->get( 'delay_js_exclude', array() );
			$delay_selected = (array) $this->settings->get( 'delay_selected', array() );
			$delay_scope    = (string) $this->settings->get( 'delay_selected_scope', 'home' );
			$apply_selected = ! empty( $delay_selected ) && ( 'site' === $delay_scope || ( function_exists( 'is_front_page' ) && is_front_page() ) );

			$delayed = preg_replace_callback(
				'/<script\b[^>]*>.*?<\/script>/is',
				static function ( $match ) use ( $script_opt, $delay_excludes, $delay_selected, $apply_selected ) {
					if ( $apply_selected && ! $script_opt->matches_selected_tag( $match[0], $delay_selected ) ) {
						return $match[0];
					}
					return $script_opt->apply_delay( $match[0], $delay_excludes );
				},
				$html
			);
			if ( is_string( $delayed ) ) {
				$html           = $delayed;
				$needs_delay_js = true;
			}
		}

		if ( $needs_delay_js && defined( 'SPEEDEX_URL' ) ) {
			$ver  = defined( 'SPEEDEX_VERSION' ) ? SPEEDEX_VERSION : '1.0.0';
			$src  = function_exists( 'esc_url' ) ? esc_url( SPEEDEX_URL . 'assets/js/delay.js?ver=' . rawurlencode( $ver ) ) : SPEEDEX_URL . 'assets/js/delay.js';
			$html = $this->inject_before_body_end( $html, '<script src="' . $src . '" defer data-no-optimize="1"></script>' ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Output-buffered delay-js runtime.
		}

		if ( $this->settings->get( 'prefetch_links', true ) && defined( 'SPEEDEX_URL' ) ) {
			$ver  = defined( 'SPEEDEX_VERSION' ) ? SPEEDEX_VERSION : '1.0.0';
			$src  = function_exists( 'esc_url' ) ? esc_url( SPEEDEX_URL . 'assets/js/prefetch.js?ver=' . rawurlencode( $ver ) ) : SPEEDEX_URL . 'assets/js/prefetch.js';
			$html = $this->inject_before_body_end( $html, '<script src="' . $src . '" defer data-no-optimize="1"></script>' ); // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Lightweight link prefetch runtime.
		}

		return $html;
	}

	/**
	 * Inject markup immediately before closing </head>.
	 *
	 * @param string $html   HTML document.
	 * @param string $markup Tags to insert.
	 * @return string
	 */
	private function inject_into_head( $html, $markup ) {
		$pos = stripos( $html, '</head>' );
		if ( false === $pos ) {
			return $html;
		}

		return substr( $html, 0, $pos ) . "\n" . $markup . "\n" . substr( $html, $pos );
	}

	/**
	 * Inject markup immediately before closing </body>.
	 *
	 * @param string $html   HTML document.
	 * @param string $markup Tags to insert.
	 * @return string
	 */
	private function inject_before_body_end( $html, $markup ) {
		$pos = strripos( $html, '</body>' );
		if ( false === $pos ) {
			return $html;
		}

		return substr( $html, 0, $pos ) . "\n" . $markup . "\n" . substr( $html, $pos );
	}
}
