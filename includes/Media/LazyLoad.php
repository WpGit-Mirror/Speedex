<?php
/**
 * Smart lazy loading for images, iframes, CSS backgrounds, and YouTube facades.
 *
 * @package Speedex
 */

namespace Speedex\Media;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Transforms below-the-fold media markup to reduce initial payload and improve LCP.
 */
final class LazyLoad {

	/**
	 * Lightweight transparent SVG placeholder preserving layout flow.
	 */
	const PLACEHOLDER_SRC = 'data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%201%201%22%3E%3C%2Fsvg%3E';

	/**
	 * Apply lazy loading to eligible <img> tags while excluding the first N images.
	 *
	 * @param string             $html          HTML markup.
	 * @param int                $exclude_first Number of leading images to keep eager for LCP.
	 * @param array<int, string> $excludes      Substring exclusions matched against tag HTML.
	 * @return string Updated HTML markup.
	 */
	public function lazy_images( $html, $exclude_first = 3, array $excludes = array() ) {
		$html          = (string) $html;
		$exclude_first = max( 0, (int) $exclude_first );
		$seen          = 0;

		if ( '' === $html || false === stripos( $html, '<img' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/<img\b[^>]*>/i',
			function ( $matches ) use ( &$seen, $exclude_first, $excludes ) {
				$tag = $matches[0];
				++$seen;

				if ( $seen <= $exclude_first || $this->is_excluded( $tag, $excludes ) ) {
					return $tag;
				}

				if ( false !== stripos( $tag, 'data-speedex-src=' ) || false !== stripos( $tag, 'loading="eager"' ) ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $tag, $src_match ) ) {
					return $tag;
				}

				$src = '' !== $src_match[1] ? $src_match[1] : $src_match[2];
				if ( 0 === strpos( $src, 'data:' ) ) {
					return $tag;
				}

				$tag = (string) preg_replace(
					'/\bsrc\s*=\s*(?:"[^"]*"|\'[^\']*\')/i',
					'src="' . self::PLACEHOLDER_SRC . '" data-speedex-src="' . $this->escape_attr( $src ) . '"',
					$tag,
					1
				);

				if ( preg_match( '/\bsrcset\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $tag, $ss_match ) ) {
					$srcset = '' !== $ss_match[1] ? $ss_match[1] : $ss_match[2];
					$tag    = (string) preg_replace(
						'/\bsrcset\s*=\s*(?:"[^"]*"|\'[^\']*\')/i',
						'data-speedex-srcset="' . $this->escape_attr( $srcset ) . '"',
						$tag,
						1
					);
				}

				if ( false === stripos( $tag, 'loading=' ) ) {
					$tag = (string) preg_replace( '/<img\b/i', '<img loading="lazy" decoding="async"', $tag, 1 );
				}

				return $tag;
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Apply lazy loading to eligible <iframe> tags.
	 *
	 * @param string             $html     HTML markup.
	 * @param array<int, string> $excludes Substring exclusions.
	 * @return string Updated HTML markup.
	 */
	public function lazy_iframes( $html, array $excludes = array() ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/<iframe\b[^>]*>[\s\S]*?<\/iframe>/i',
			function ( $matches ) use ( $excludes ) {
				$tag = $matches[0];
				if ( $this->is_excluded( $tag, $excludes ) || false !== stripos( $tag, 'data-speedex-src=' ) ) {
					return $tag;
				}

				if ( ! preg_match( '/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $tag, $src_match ) ) {
					return $tag;
				}

				$src = '' !== $src_match[1] ? $src_match[1] : $src_match[2];
				if ( 0 === strpos( $src, 'about:' ) ) {
					return $tag;
				}

				$tag = (string) preg_replace(
					'/\bsrc\s*=\s*(?:"[^"]*"|\'[^\']*\')/i',
					'src="about:blank" data-speedex-src="' . $this->escape_attr( $src ) . '" loading="lazy"',
					$tag,
					1
				);

				return $tag;
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Replace YouTube iframe embeds with a lightweight click-to-play facade.
	 *
	 * @param string $html HTML markup.
	 * @return string Updated HTML markup.
	 */
	public function apply_youtube_facade( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, 'youtube' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'#<iframe\b[^>]*src\s*=\s*["\'](?:https?:)?//(?:www\.)?(?:youtube\.com|youtube-nocookie\.com)/embed/([A-Za-z0-9_\-]{11})[^"\']*["\'][^>]*>[\s\S]*?</iframe>#i',
			function ( $matches ) {
				$video_id = $matches[1];
				$label    = function_exists( 'esc_attr__' )
					? esc_attr__( 'Play video', 'speedex' )
					: 'Play video';
				$embed    = 'https://www.youtube-nocookie.com/embed/' . $video_id . '?autoplay=1';
				$thumb    = 'https://i.ytimg.com/vi/' . $video_id . '/hqdefault.jpg';

				return '<div class="speedex-yt-facade" data-speedex-embed="' . $this->escape_attr( $embed ) . '">'
					. '<img src="' . $this->escape_attr( $thumb ) . '" alt="' . $label . '" loading="lazy" decoding="async">'
					. '<button type="button" class="speedex-yt-play" aria-label="' . $label . '"></button>'
					. '</div>';
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Defer inline CSS background-image URLs using data-speedex-bg attributes.
	 *
	 * @param string $html HTML markup.
	 * @return string Updated HTML markup.
	 */
	public function lazy_backgrounds( $html ) {
		$html = (string) $html;
		if ( '' === $html || false === stripos( $html, 'background-image' ) ) {
			return $html;
		}

		$updated = preg_replace_callback(
			'/style\s*=\s*(["\'])([^"\']*background-image\s*:\s*url\(([^)]+)\)[^"\']*)\1/i',
			function ( $matches ) {
				$quote  = $matches[1];
				$style  = $matches[2];
				$raw_bg = trim( $matches[3], " \t\"'" );

				if ( '' === $raw_bg || 0 === strpos( $raw_bg, 'data:' ) ) {
					return $matches[0];
				}

				$stripped = trim( (string) preg_replace( '/background-image\s*:\s*url\([^)]+\)\s*;?/i', '', $style ) );
				$bg_attr  = 'data-speedex-bg="' . $this->escape_attr( $raw_bg ) . '"';

				if ( '' === $stripped ) {
					return $bg_attr;
				}

				return 'style=' . $quote . $stripped . $quote . ' ' . $bg_attr;
			},
			$html
		);

		return is_string( $updated ) ? $updated : $html;
	}

	/**
	 * Check whether a media tag matches exclusion markers or patterns.
	 *
	 * @param string             $tag      HTML tag string.
	 * @param array<int, string> $excludes Exclusion substrings.
	 * @return bool
	 */
	private function is_excluded( $tag, array $excludes ) {
		if ( false !== stripos( $tag, 'data-no-lazy' ) || false !== stripos( $tag, 'data-skip-lazy' ) || false !== stripos( $tag, 'skip-lazy' ) ) {
			return true;
		}

		foreach ( $excludes as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && false !== stripos( $tag, $pattern ) ) {
				return true;
			}
		}

		return false;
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
