<?php
/**
 * Cumulative Layout Shift (CLS) prevention for images and iframes.
 *
 * @package Speedex
 */

namespace Speedex\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects missing explicit dimensions and safe aspect-ratio rules on local media elements.
 */
final class ClsOptimizer {

	/**
	 * Inject missing width and height attributes on <img> tags using a dimension resolver.
	 *
	 * @param string        $html     HTML markup.
	 * @param callable|null $resolver Callback accepting image URL and returning [width, height] or null.
	 * @return string Updated HTML markup.
	 */
	public function add_missing_image_dimensions( $html, $resolver = null ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, '<img' ) || ! is_callable( $resolver ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $matches ) use ( $resolver ) {
				$tag = $matches[0];

				$has_width  = 1 === preg_match( '/\bwidth\s*=/i', $tag );
				$has_height = 1 === preg_match( '/\bheight\s*=/i', $tag );
				if ( $has_width && $has_height ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $tag, $src_match ) ) {
					return $tag;
				}

				$src = '' !== $src_match[1] ? $src_match[1] : $src_match[2];
				if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
					return $tag;
				}

				$dims = call_user_func( $resolver, $src );
				if ( ! is_array( $dims ) || count( $dims ) < 2 ) {
					return $tag;
				}

				$width  = (int) $dims[0];
				$height = (int) $dims[1];
				if ( $width <= 0 || $height <= 0 ) {
					return $tag;
				}

				$inject = '';
				if ( ! $has_width ) {
					$inject .= ' width="' . $width . '"';
				}
				if ( ! $has_height ) {
					$inject .= ' height="' . $height . '"';
				}

				return (string) preg_replace( '/<img\b/i', '<img' . $inject, $tag, 1 );
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Inject fallback width and height attributes on <iframe> tags missing dimensions.
	 *
	 * @param string $html           HTML markup.
	 * @param int    $default_width  Fallback width in pixels.
	 * @param int    $default_height Fallback height in pixels.
	 * @return string Updated HTML markup.
	 */
	public function add_missing_iframe_dimensions( $html, $default_width = 560, $default_height = 315 ) {
		$html           = (string) $html;
		$default_width  = max( 1, (int) $default_width );
		$default_height = max( 1, (int) $default_height );

		if ( '' === $html || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/<iframe\b[^>]*>/i',
			static function ( $matches ) use ( $default_width, $default_height ) {
				$tag        = $matches[0];
				$has_width  = 1 === preg_match( '/\bwidth\s*=/i', $tag );
				$has_height = 1 === preg_match( '/\bheight\s*=/i', $tag );

				if ( $has_width && $has_height ) {
					return $tag;
				}

				$inject = '';
				if ( ! $has_width ) {
					$inject .= ' width="' . $default_width . '"';
				}
				if ( ! $has_height ) {
					$inject .= ' height="' . $default_height . '"';
				}

				return (string) preg_replace( '/<iframe\b/i', '<iframe' . $inject, $tag, 1 );
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Append a CSS aspect-ratio inline style when missing from a media tag.
	 *
	 * @param string $tag_html Original HTML tag.
	 * @param int    $width    Intrinsic width.
	 * @param int    $height   Intrinsic height.
	 * @return string Updated tag HTML.
	 */
	public function inject_aspect_ratio_style( $tag_html, $width, $height ) {
		$tag_html = (string) $tag_html;
		$width    = (int) $width;
		$height   = (int) $height;

		if ( $width <= 0 || $height <= 0 || false !== stripos( $tag_html, 'aspect-ratio' ) ) {
			return $tag_html;
		}

		$ratio = 'aspect-ratio:' . $width . '/' . $height . ';';

		if ( preg_match( '/\bstyle\s*=\s*(["\'])([^"\']*)\1/i', $tag_html, $matches ) ) {
			$quote    = $matches[1];
			$existing = rtrim( trim( $matches[2] ), ';' );
			$new_val  = '' === $existing ? $ratio : $existing . ';' . $ratio;

			return (string) preg_replace(
				'/\bstyle\s*=\s*(["\'])[^"\']*\1/i',
				'style=' . $quote . $new_val . $quote,
				$tag_html,
				1
			);
		}

		return (string) preg_replace( '/^<([a-z0-9\-]+)\b/i', '<$1 style="' . $ratio . '"', $tag_html, 1 );
	}

	/**
	 * Resolve intrinsic dimensions strictly for local files (never remote URLs).
	 *
	 * @param string $src      Image URL.
	 * @param string $base_url Base uploads or site URL.
	 * @param string $base_dir Matching local filesystem directory.
	 * @return array<int, int>|null [width, height] or null when external/unreadable.
	 */
	public function resolve_local_dimensions( $src, $base_url, $base_dir ) {
		$src      = trim( (string) $src );
		$base_url = rtrim( trim( (string) $base_url ), '/' );
		$base_dir = rtrim( str_replace( '\\', '/', trim( (string) $base_dir ) ), '/' );

		if ( '' === $src || '' === $base_url || '' === $base_dir ) {
			return null;
		}

		if ( 0 !== strpos( $src, $base_url . '/' ) ) {
			return null;
		}

		$relative = rawurldecode( substr( $src, strlen( $base_url ) + 1 ) );
		$q_pos    = strpos( $relative, '?' );
		if ( false !== $q_pos ) {
			$relative = substr( $relative, 0, $q_pos );
		}

		if ( '' === $relative || false !== strpos( $relative, '..' ) || false !== strpos( $relative, "\0" ) ) {
			return null;
		}

		$path = $base_dir . '/' . ltrim( str_replace( '\\', '/', $relative ), '/' );
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		$size = function_exists( 'wp_getimagesize' ) ? wp_getimagesize( $path ) : getimagesize( $path );
		if ( ! is_array( $size ) || empty( $size[0] ) || empty( $size[1] ) ) {
			return null;
		}

		return array( (int) $size[0], (int) $size[1] );
	}
}
