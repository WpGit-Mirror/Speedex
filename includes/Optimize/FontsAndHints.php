<?php
/**
 * Font optimization and Resource Hints builder.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Improves FCP/LCP/CLS through font-display swap, WOFF2 preloading, and safe resource hints.
 */
final class FontsAndHints {

	/**
	 * Third-party script origins commonly delayed until user interaction.
	 *
	 * @return array<int, string>
	 */
	public function get_delayed_preconnect_hosts() {
		return array(
			'www.googletagmanager.com',
			'googletagmanager.com',
			'www.google-analytics.com',
			'google-analytics.com',
			'ssl.google-analytics.com',
			'connect.facebook.net',
			'www.facebook.com',
			'static.hotjar.com',
			'script.hotjar.com',
			'www.clarity.ms',
			'stats.wp.com',
			'mc.yandex.ru',
			'pagead2.googlesyndication.com',
			'googleads.g.doubleclick.net',
			'cdn.segment.com',
		);
	}

	/**
	 * Remove unused preconnect link tags (e.g. delayed third-party script origins) from HTML.
	 *
	 * @param string             $html            Rendered HTML document.
	 * @param bool               $delay_js_active Whether Delay JavaScript is active.
	 * @param array<int, string> $extra_origins   Optional additional origins to strip.
	 * @return string
	 */
	public function remove_unused_preconnect_hints( $html, $delay_js_active = false, array $extra_origins = array() ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, 'preconnect' ) ) {
			return $html;
		}

		$blocked_hosts = array();
		if ( $delay_js_active ) {
			foreach ( $this->get_delayed_preconnect_hosts() as $host ) {
				$blocked_hosts[ strtolower( $host ) ] = true;
			}
		}

		foreach ( $extra_origins as $origin ) {
			$parts = wp_parse_url( trim( (string) $origin ) );
			if ( ! empty( $parts['host'] ) ) {
				$blocked_hosts[ strtolower( (string) $parts['host'] ) ] = true;
			}
		}

		if ( empty( $blocked_hosts ) ) {
			return $html;
		}

		$cleaned = preg_replace_callback(
			'#<link\b[^>]*rel\s*=\s*["\']preconnect["\'][^>]*>\s*#i',
			static function ( $matches ) use ( $blocked_hosts ) {
				$tag = $matches[0];
				if ( 1 !== preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href_match ) ) {
					return $tag;
				}
				$parts = wp_parse_url( trim( $href_match[1] ) );
				$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
				if ( '' !== $host && isset( $blocked_hosts[ $host ] ) ) {
					return '';
				}
				return $tag;
			},
			$html
		);

		return is_string( $cleaned ) ? $cleaned : $html;
	}

	/**
	 * Filter out preconnect origins that should not be emitted when Delay JS is active.
	 *
	 * @param array<int, string> $origins         Configured preconnect origins.
	 * @param bool               $delay_js_active Whether Delay JavaScript is active.
	 * @return array<int, string>
	 */
	public function filter_preconnect_origins( array $origins, $delay_js_active = false ) {
		if ( ! $delay_js_active ) {
			return $origins;
		}

		$blocked = array_flip( $this->get_delayed_preconnect_hosts() );
		$kept    = array();

		foreach ( $origins as $origin ) {
			$parts = wp_parse_url( trim( (string) $origin ) );
			$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
			if ( '' !== $host && isset( $blocked[ $host ] ) ) {
				continue;
			}
			$kept[] = $origin;
		}

		return $kept;
	}

	/**
	 * Rewrite local stylesheet CSS files that define @font-face without font-display: swap.
	 *
	 * Only operates on local files inside WP_CONTENT_DIR (no remote HTTP fetches).
	 *
	 * @param string $html Rendered HTML document.
	 * @return string
	 */
	public function ensure_font_display_swap_in_stylesheets( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, 'stylesheet' ) ) {
			return $html;
		}

		if ( ! defined( 'WP_CONTENT_DIR' ) || ! function_exists( 'content_url' ) ) {
			return $html;
		}

		$content_dir = wp_normalize_path( realpath( WP_CONTENT_DIR ) ? realpath( WP_CONTENT_DIR ) : WP_CONTENT_DIR );
		$content_url = untrailingslashit( content_url() );
		$cache_dir   = trailingslashit( $content_dir ) . 'cache/speedex/fonts';
		$cache_url   = $content_url . '/cache/speedex/fonts';
		$self        = $this;

		$updated = preg_replace_callback(
			'/<link\b[^>]*rel=["\']stylesheet["\'][^>]*>/i',
			static function ( $match ) use ( $self, $content_dir, $content_url, $cache_dir, $cache_url ) {
				$tag = $match[0];
				if ( 1 !== preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href_match ) ) {
					return $tag;
				}

				$raw_href = trim( html_entity_decode( $href_match[1], ENT_QUOTES, 'UTF-8' ) );
				if ( false !== strpos( $raw_href, '/cache/speedex/fonts/' ) ) {
					return $tag;
				}

				$clean_href = preg_replace( '/[?#].*$/', '', $raw_href );
				if ( ! is_string( $clean_href ) || 0 !== stripos( $clean_href, $content_url ) ) {
					return $tag;
				}

				$relative = ltrim( substr( $clean_href, strlen( $content_url ) ), '/' );
				if ( '' === $relative || false !== strpos( $relative, '..' ) ) {
					return $tag;
				}

				$abs_path = realpath( trailingslashit( $content_dir ) . $relative );
				if ( false === $abs_path || ! is_file( $abs_path ) || ! is_readable( $abs_path ) ) {
					return $tag;
				}

				$norm_path = wp_normalize_path( $abs_path );
				if ( 0 !== strpos( $norm_path, trailingslashit( $content_dir ) ) ) {
					return $tag;
				}

				$file_size = filesize( $abs_path );
				if ( false === $file_size || $file_size > 524288 ) {
					return $tag;
				}

				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local stylesheet inside WP_CONTENT_DIR.
				$css = file_get_contents( $abs_path );
				if ( ! is_string( $css ) || false === stripos( $css, '@font-face' ) ) {
					return $tag;
				}

				$patched = $self->force_font_display_swap( $css );
				if ( $patched === $css ) {
					return $tag;
				}

				$base_url = trailingslashit( dirname( $clean_href ) );
				$patched  = $self->absolutize_css_urls( $patched, $base_url );

				$mtime      = (int) filemtime( $abs_path );
				$cache_name = 'fontswap-' . md5( $norm_path . '|' . $mtime ) . '.css';
				$cache_file = trailingslashit( $cache_dir ) . $cache_name;

				if ( ! is_file( $cache_file ) ) {
					if ( ! is_dir( $cache_dir ) ) {
						wp_mkdir_p( $cache_dir );
					}
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing hashed local CSS cache inside wp-content/cache/speedex/fonts/.
					if ( false === @file_put_contents( $cache_file, $patched ) ) {
						return $tag;
					}
				}

				$new_url = esc_url( trailingslashit( $cache_url ) . $cache_name );
				return str_replace( $href_match[1], $new_url, $tag );
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Ensure every @font-face block uses font-display: swap (replacing auto/block or adding it when missing).
	 *
	 * @param string $css Raw CSS source.
	 * @return string
	 */
	public function force_font_display_swap( $css ) {
		$css = (string) $css;
		if ( '' === $css || false === stripos( $css, '@font-face' ) ) {
			return $css;
		}

		$updated = preg_replace_callback(
			'/@font-face\s*\{([^}]*)\}/i',
			static function ( $matches ) {
				$body = $matches[1];
				if ( 1 === preg_match( '/\bfont-display\s*:\s*swap\b/i', $body ) ) {
					return $matches[0];
				}
				if ( 1 === preg_match( '/\bfont-display\s*:\s*(?:auto|block)\b/i', $body ) ) {
					$replaced = preg_replace( '/\bfont-display\s*:\s*(?:auto|block)\b/i', 'font-display: swap', $body );
					return '@font-face {' . ( is_string( $replaced ) ? $replaced : $body ) . '}';
				}
				if ( 1 === preg_match( '/\bfont-display\s*:/i', $body ) ) {
					return $matches[0];
				}
				$trimmed = rtrim( $body, " \t\r\n;" );
				return '@font-face {' . $trimmed . '; font-display: swap; }';
			},
			$css
		);

		return is_string( $updated ) ? $updated : $css;
	}

	/**
	 * Convert relative url(...) references in CSS to absolute URLs based on the stylesheet directory.
	 *
	 * @param string $css      CSS source.
	 * @param string $base_url Absolute URL with trailing slash pointing to the original CSS directory.
	 * @return string
	 */
	public function absolutize_css_urls( $css, $base_url ) {
		$base_url = rtrim( (string) $base_url, "/\\" ) . '/';

		$updated = preg_replace_callback(
			'/url\(\s*(["\']?)([^"\')]+)\1\s*\)/i',
			static function ( $match ) use ( $base_url ) {
				$quote = $match[1];
				$url   = trim( $match[2] );
				if (
					'' === $url
					|| '/' === $url[0]
					|| 0 === stripos( $url, 'http://' )
					|| 0 === stripos( $url, 'https://' )
					|| 0 === stripos( $url, 'data:' )
					|| 0 === strpos( $url, '#' )
				) {
					return $match[0];
				}
				return 'url(' . $quote . $base_url . $url . $quote . ')';
			},
			(string) $css
		);

		return is_string( $updated ) ? $updated : (string) $css;
	}

	/**
	 * Ensure every @font-face block declares font-display: swap when omitted.
	 *
	 * @param string $css Raw CSS source.
	 * @return string Updated CSS source.
	 */
	public function ensure_font_display_swap( $css ) {
		$css = (string) $css;
		if ( '' === $css || false === stripos( $css, '@font-face' ) ) {
			return $css;
		}

		$updated = preg_replace_callback(
			'/@font-face\s*\{([^}]*)\}/i',
			static function ( $matches ) {
				$body = $matches[1];
				if ( 1 === preg_match( '/\bfont-display\s*:/i', $body ) ) {
					return $matches[0];
				}
				$trimmed = rtrim( $body, " \t\r\n;" );
				return '@font-face {' . $trimmed . '; font-display: swap; }';
			},
			$css
		);

		return is_string( $updated ) ? $updated : $css;
	}

	/**
	 * Remove Google Fonts stylesheet and preconnect links from HTML markup.
	 *
	 * @param string $html Rendered HTML document.
	 * @return string Cleaned HTML document.
	 */
	public function strip_google_fonts( $html ) {
		$html = (string) $html;
		if ( '' === $html ) {
			return '';
		}

		$cleaned = preg_replace(
			'#<link\b[^>]*href\s*=\s*["\'][^"\']*(?:fonts\.googleapis\.com|fonts\.gstatic\.com)[^"\']*["\'][^>]*>\s*#i',
			'',
			$html
		);

		return is_string( $cleaned ) ? $cleaned : $html;
	}

	/**
	 * Build a strictly escaped <link rel="preload"> HTML tag.
	 *
	 * @param string $url           Resource URL.
	 * @param string $as            Resource type (e.g. 'font', 'image', 'style', 'script').
	 * @param string $mime          Optional MIME type (e.g. 'font/woff2').
	 * @param bool   $crossorigin   Whether to include crossorigin attribute.
	 * @param string $fetchpriority Optional fetchpriority ('high', 'low', 'auto').
	 * @return string HTML tag, or empty string when URL or type is invalid.
	 */
	public function build_preload_tag( $url, $as, $mime = '', $crossorigin = false, $fetchpriority = '' ) {
		$safe_url = $this->sanitize_url( $url );
		$safe_as  = strtolower( trim( (string) $as ) );
		$allowed  = array( 'font', 'image', 'style', 'script', 'fetch' );

		if ( '' === $safe_url || ! in_array( $safe_as, $allowed, true ) ) {
			return '';
		}

		$attrs = array(
			'rel="preload"',
			'as="' . $this->escape_attr( $safe_as ) . '"',
			'href="' . $this->escape_attr( $safe_url ) . '"',
		);

		$safe_mime = trim( (string) $mime );
		if ( '' !== $safe_mime && 1 === preg_match( '/^[a-z0-9.\-]+\/[a-z0-9.\-+]+$/i', $safe_mime ) ) {
			$attrs[] = 'type="' . $this->escape_attr( $safe_mime ) . '"';
		}

		if ( $crossorigin || 'font' === $safe_as ) {
			$attrs[] = 'crossorigin';
		}

		$priority = strtolower( trim( (string) $fetchpriority ) );
		if ( in_array( $priority, array( 'high', 'low', 'auto' ), true ) ) {
			$attrs[] = 'fetchpriority="' . $priority . '"';
		}

		return '<link ' . implode( ' ', $attrs ) . '>';
	}

	/**
	 * Build deduplicated preconnect, dns-prefetch, and WOFF2 font preload tags.
	 *
	 * @param array<int, string> $preconnect    Origin URLs for preconnect.
	 * @param array<int, string> $dns_prefetch  Origin URLs for dns-prefetch.
	 * @param array<int, string> $preload_fonts WOFF2 font URLs to preload.
	 * @return array<int, string> Ordered list of escaped <link> HTML tags.
	 */
	public function build_resource_hints( array $preconnect = array(), array $dns_prefetch = array(), array $preload_fonts = array() ) {
		$tags = array();
		$seen = array();

		foreach ( $preconnect as $origin ) {
			$clean = $this->sanitize_origin( $origin );
			if ( '' !== $clean && empty( $seen[ 'pre:' . $clean ] ) ) {
				$seen[ 'pre:' . $clean ] = true;
				$tags[]                  = '<link rel="preconnect" href="' . $this->escape_attr( $clean ) . '" crossorigin>';
			}
		}

		foreach ( $dns_prefetch as $origin ) {
			$clean = $this->sanitize_origin( $origin );
			if ( '' !== $clean && empty( $seen[ 'dns:' . $clean ] ) ) {
				$seen[ 'dns:' . $clean ] = true;
				$tags[]                  = '<link rel="dns-prefetch" href="' . $this->escape_attr( $clean ) . '">';
			}
		}

		foreach ( $preload_fonts as $font_url ) {
			$clean = $this->sanitize_url( $font_url );
			if ( '' !== $clean && empty( $seen[ 'font:' . $clean ] ) ) {
				$seen[ 'font:' . $clean ] = true;
				$tag                      = $this->build_preload_tag( $clean, 'font', 'font/woff2', true );
				if ( '' !== $tag ) {
					$tags[] = $tag;
				}
			}
		}

		return $tags;
	}

	/**
	 * Normalize and validate an origin URL (scheme://host).
	 *
	 * @param string $origin Raw origin URL.
	 * @return string
	 */
	private function sanitize_origin( $origin ) {
		$url = $this->sanitize_url( $origin );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return '';
		}

		return $scheme . '://' . strtolower( (string) $parts['host'] );
	}

	/**
	 * Sanitize a URL safely in both WordPress and standalone test contexts.
	 *
	 * @param string $url Raw URL.
	 * @return string
	 */
	private function sanitize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		return function_exists( 'esc_url_raw' ) ? esc_url_raw( $url ) : ( filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '' );
	}

	/**
	 * Escape an HTML attribute value safely.
	 *
	 * @param string $value Raw attribute value.
	 * @return string
	 */
	private function escape_attr( $value ) {
		return function_exists( 'esc_attr' )
			? esc_attr( $value )
			: htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}
}
