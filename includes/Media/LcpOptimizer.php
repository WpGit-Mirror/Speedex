<?php
/**
 * Largest Contentful Paint (LCP) discovery, preload hints, and WooCommerce gallery boost.
 *
 * @package Speedex
 */

namespace Speedex\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optimizes above-the-fold LCP images and product galleries for faster visual rendering.
 */
final class LcpOptimizer {

	/**
	 * Discover the most likely LCP <img> URL from rendered HTML markup.
	 *
	 * @param string $html Rendered HTML document.
	 * @return string Image URL or empty string when no candidate found.
	 */
	public function discover_lcp_image( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, '<img' ) ) {
			return '';
		}

		// Prefer WooCommerce main gallery image or featured wp-post-image first.
		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $matches ) ) {
			$fallback = '';

			foreach ( $matches[0] as $tag ) {
				$src = $this->extract_attr( $tag, 'src' );
				if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
					continue;
				}

				if ( false !== stripos( $tag, 'wp-post-image' ) || false !== stripos( $tag, 'fetchpriority="high"' ) ) {
					return $src;
				}

				if ( '' === $fallback ) {
					$fallback = $src;
				}
			}

			return $fallback;
		}

		return '';
	}

	/**
	 * Boost the LCP <img> tag with eager loading, sync decoding, and fetchpriority="high".
	 *
	 * @param string $html       HTML markup.
	 * @param string $target_src Optional specific image URL to boost.
	 * @return string Updated HTML markup.
	 */
	public function boost_lcp_image( $html, $target_src = '' ) {
		$html       = (string) $html;
		$target_src = trim( (string) $target_src );

		if ( '' === $html || false === stripos( $html, '<img' ) ) {
			return $html;
		}

		$boosted = false;

		$updated = preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $matches ) use ( &$boosted, $target_src ) {
				$tag = $matches[0];
				if ( $boosted ) {
					return $tag;
				}

				$src = $this->extract_attr( $tag, 'src' );
				if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
					return $tag;
				}

				if ( '' !== $target_src && $src !== $target_src ) {
					return $tag;
				}

				$boosted = true;
				return $this->apply_high_priority_attrs( $tag );
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Boost the first WooCommerce product gallery image for faster product-page LCP.
	 *
	 * @param string $html HTML markup.
	 * @return string Updated HTML markup.
	 */
	public function boost_product_gallery( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, 'woocommerce-product-gallery' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/(<div\b[^>]*class\s*=\s*["\'][^"\']*woocommerce-product-gallery__image[^"\']*["\'][^>]*>[\s\S]*?)(<img\b[^>]*>)/i',
			function ( $matches ) {
				return $matches[1] . $this->apply_high_priority_attrs( $matches[2] );
			},
			$html,
			1
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Build a strictly escaped <link rel="preload" as="image"> tag for the LCP image.
	 *
	 * @param string $image_url Image URL.
	 * @param string $srcset    Optional responsive imagesrcset value.
	 * @param string $sizes     Optional responsive imagesizes value.
	 * @return string HTML tag or empty string if URL is invalid.
	 */
	public function build_preload_hint( $image_url, $srcset = '', $sizes = '' ) {
		$safe_url = function_exists( 'esc_url_raw' )
			? esc_url_raw( trim( (string) $image_url ) )
			: ( filter_var( trim( (string) $image_url ), FILTER_VALIDATE_URL ) ? trim( (string) $image_url ) : '' );

		if ( '' === $safe_url ) {
			return '';
		}

		$attrs = array(
			'rel="preload"',
			'as="image"',
			'href="' . $this->escape_attr( $safe_url ) . '"',
			'fetchpriority="high"',
		);

		$srcset = trim( (string) $srcset );
		if ( '' !== $srcset ) {
			$attrs[] = 'imagesrcset="' . $this->escape_attr( $srcset ) . '"';
		}

		$sizes = trim( (string) $sizes );
		if ( '' !== $sizes ) {
			$attrs[] = 'imagesizes="' . $this->escape_attr( $sizes ) . '"';
		}

		return '<link ' . implode( ' ', $attrs ) . '>';
	}

	/**
	 * Rewrite an <img> tag to load eagerly with high fetch priority.
	 *
	 * @param string $tag Original <img> tag.
	 * @return string Updated <img> tag.
	 */
	private function apply_high_priority_attrs( $tag ) {
		$tag = (string) preg_replace( '/\s+loading\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $tag );
		$tag = (string) preg_replace( '/\s+decoding\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $tag );
		$tag = (string) preg_replace( '/\s+fetchpriority\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', '', $tag );

		$updated = preg_replace(
			'/<img\b/i',
			'<img fetchpriority="high" loading="eager" decoding="sync"',
			$tag,
			1
		);

		return is_string( $updated ) ? $updated : $tag;
	}

	/**
	 * Extract an attribute value from an HTML tag.
	 *
	 * @param string $tag  HTML tag string.
	 * @param string $attr Attribute name.
	 * @return string
	 */
	private function extract_attr( $tag, $attr ) {
		$pattern = '/\b' . preg_quote( $attr, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i';
		if ( preg_match( $pattern, $tag, $matches ) ) {
			return trim( '' !== $matches[1] ? $matches[1] : $matches[2] );
		}

		return '';
	}

	/**
	 * Escape an HTML attribute value safely.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private function escape_attr( $value ) {
		return function_exists( 'esc_attr' )
			? esc_attr( $value )
			: htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
	}
}
