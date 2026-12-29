<?php
/**
 * Unused CSS pruning and non-blocking stylesheet delivery (RUCSS).
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extracts used DOM tokens and prunes or defers unused CSS rules safely.
 */
final class UsedCss {

	/**
	 * Extract used tag names, class names, and IDs from HTML markup.
	 *
	 * @param string $html Rendered HTML document.
	 * @return array<string, array<string, bool>> Sets of 'tags', 'classes', and 'ids'.
	 */
	public function extract_used_tokens( $html ) {
		$tokens = array(
			'tags'    => array(
				'html' => true,
				'body' => true,
			),
			'classes' => array(),
			'ids'     => array(),
		);

		// Ignore script and style contents so JS/CSS strings do not pollute DOM tokens.
		$clean = preg_replace( '#<(script|style)\b[^>]*>[\s\S]*?</\1>#i', '', (string) $html );
		if ( ! is_string( $clean ) ) {
			$clean = (string) $html;
		}

		if ( preg_match_all( '/<([a-z][a-z0-9\-]*)\b/i', $clean, $tag_matches ) ) {
			foreach ( $tag_matches[1] as $tag ) {
				$tokens['tags'][ strtolower( $tag ) ] = true;
			}
		}

		if ( preg_match_all( '/\bclass\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $clean, $class_matches ) ) {
			$count = count( $class_matches[0] );
			for ( $i = 0; $i < $count; $i++ ) {
				$raw = '' !== $class_matches[1][ $i ] ? $class_matches[1][ $i ] : $class_matches[2][ $i ];
				foreach ( preg_split( '/\s+/', trim( $raw ) ) as $cls ) {
					if ( '' !== $cls ) {
						$tokens['classes'][ $cls ] = true;
					}
				}
			}
		}

		if ( preg_match_all( '/\bid\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $clean, $id_matches ) ) {
			$count = count( $id_matches[0] );
			for ( $i = 0; $i < $count; $i++ ) {
				$id = trim( '' !== $id_matches[1][ $i ] ? $id_matches[1][ $i ] : $id_matches[2][ $i ] );
				if ( '' !== $id ) {
					$tokens['ids'][ $id ] = true;
				}
			}
		}

		return $tokens;
	}

	/**
	 * Determine whether a single CSS selector is used or safelisted.
	 *
	 * @param string                             $selector Single selector (no top-level commas).
	 * @param array<string, array<string, bool>> $tokens   Output of extract_used_tokens().
	 * @param array<int, string>                 $safelist Safelisted selector fragments.
	 * @return bool
	 */
	public function selector_is_used( $selector, array $tokens, array $safelist = array() ) {
		$selector = trim( (string) $selector );
		if ( '' === $selector ) {
			return false;
		}

		if ( '*' === $selector || false !== stripos( $selector, ':root' ) ) {
			return true;
		}

		foreach ( $safelist as $safe ) {
			$safe = trim( (string) $safe );
			if ( '' !== $safe && false !== strpos( $selector, $safe ) ) {
				return true;
			}
		}

		// Strip pseudo-elements, pseudo-classes, and attribute brackets for token matching.
		$base = preg_replace( '/\[[^\]]*\]/', '', $selector );
		$base = preg_replace( '/:{1,2}[a-z\-]+(?:\([^)]*\))?/i', '', (string) $base );
		$base = trim( (string) $base );

		if ( '' === $base ) {
			return true;
		}

		if ( preg_match_all( '/\.([A-Za-z0-9_\-]+)/', $base, $cls_matches ) ) {
			foreach ( $cls_matches[1] as $cls ) {
				if ( empty( $tokens['classes'][ $cls ] ) ) {
					return false;
				}
			}
			return true;
		}

		if ( preg_match_all( '/#([A-Za-z0-9_\-]+)/', $base, $id_matches ) ) {
			foreach ( $id_matches[1] as $id ) {
				if ( empty( $tokens['ids'][ $id ] ) ) {
					return false;
				}
			}
			return true;
		}

		// Fallback to element tag matching.
		$tag_part = preg_split( '/[\s>+~]+/', $base );
		if ( is_array( $tag_part ) ) {
			foreach ( $tag_part as $piece ) {
				$piece = strtolower( trim( $piece ) );
				if ( '' !== $piece && preg_match( '/^[a-z][a-z0-9\-]*$/', $piece ) ) {
					if ( empty( $tokens['tags'][ $piece ] ) ) {
						return false;
					}
				}
			}
		}

		return true;
	}

	/**
	 * Prune unused rules from a CSS stylesheet while keeping essential at-rules and media blocks.
	 *
	 * @param string             $css      Raw CSS stylesheet source.
	 * @param string             $html     Rendered HTML document.
	 * @param array<int, string> $safelist Selector fragments to always preserve.
	 * @return string Pruned CSS output.
	 */
	public function prune_css( $css, $html, array $safelist = array() ) {
		$tokens = $this->extract_used_tokens( $html );
		$minify = new Minify();
		$clean  = $minify->minify_css( $css );

		if ( '' === $clean ) {
			return '';
		}

		return $this->prune_block( $clean, $tokens, $safelist );
	}

	/**
	 * Rewrite a stylesheet <link> tag according to the selected RUCSS behavior.
	 *
	 * @param string             $tag_html Original HTML <link rel="stylesheet"> tag.
	 * @param string             $behavior One of: 'delay', 'async', 'remove'.
	 * @param array<int, string> $excludes Asset URL substrings to leave untouched.
	 * @return string Rewritten tag HTML.
	 */
	public function rewrite_stylesheet_tag( $tag_html, $behavior = 'delay', array $excludes = array() ) {
		$tag_html = (string) $tag_html;
		if ( ! preg_match( '/\bhref\s*=\s*(?:"([^"]+)"|\'([^\']+)\')/i', $tag_html, $href_match ) ) {
			return $tag_html;
		}

		$href = '' !== $href_match[1] ? $href_match[1] : $href_match[2];
		foreach ( $excludes as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && false !== stripos( $href, $pattern ) ) {
				return $tag_html;
			}
		}

		$behavior = in_array( $behavior, array( 'delay', 'async', 'remove' ), true ) ? $behavior : 'delay';

		if ( 'remove' === $behavior ) {
			return '';
		}

		$safe_href = function_exists( 'esc_url' ) ? esc_url( $href ) : htmlspecialchars( $href, ENT_QUOTES, 'UTF-8' );

		if ( 'async' === $behavior ) {
			return '<link rel="preload" as="style" href="' . $safe_href . '" onload="this.onload=null;this.rel=\'stylesheet\'">'
				. '<noscript><link rel="stylesheet" href="' . $safe_href . '"></noscript>'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Rewrites already-enqueued stylesheet link tags during HTML output buffering.
		}

		return '<link rel="stylesheet" data-speedex-href="' . $safe_href . '" media="print">'; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Rewrites already-enqueued stylesheet link tags during HTML output buffering.
	}

	/**
	 * Recursively walk CSS rules at the current brace level and keep used rules.
	 *
	 * @param string                             $css      Minified CSS block.
	 * @param array<string, array<string, bool>> $tokens   Used DOM tokens.
	 * @param array<int, string>                 $safelist Safelist patterns.
	 * @return string
	 */
	private function prune_block( $css, array $tokens, array $safelist ) {
		$len    = strlen( $css );
		$pos    = 0;
		$output = '';

		while ( $pos < $len ) {
			$brace_open = strpos( $css, '{', $pos );
			$semicolon  = strpos( $css, ';', $pos );

			// Top-level statement (e.g. @charset or @import).
			if ( false !== $semicolon && ( false === $brace_open || $semicolon < $brace_open ) ) {
				$output .= substr( $css, $pos, $semicolon - $pos + 1 );
				$pos     = $semicolon + 1;
				continue;
			}

			if ( false === $brace_open ) {
				break;
			}

			$prelude = trim( substr( $css, $pos, $brace_open - $pos ) );
			$depth   = 1;
			$cursor  = $brace_open + 1;

			while ( $cursor < $len && $depth > 0 ) {
				$ch = $css[ $cursor ];
				if ( '{' === $ch ) {
					++$depth;
				} elseif ( '}' === $ch ) {
					--$depth;
				}
				++$cursor;
			}

			$inner = substr( $css, $brace_open + 1, $cursor - $brace_open - 2 );
			$pos   = $cursor;

			if ( 0 === strpos( $prelude, '@' ) ) {
				if ( 0 === stripos( $prelude, '@media' ) || 0 === stripos( $prelude, '@supports' ) ) {
					$pruned_inner = $this->prune_block( $inner, $tokens, $safelist );
					if ( '' !== $pruned_inner ) {
						$output .= $prelude . '{' . $pruned_inner . '}';
					}
				} else {
					// Preserve @font-face, @keyframes, @layer, etc.
					$output .= $prelude . '{' . $inner . '}';
				}
				continue;
			}

			$kept_selectors = array();
			foreach ( explode( ',', $prelude ) as $sel ) {
				$sel = trim( $sel );
				if ( $this->selector_is_used( $sel, $tokens, $safelist ) ) {
					$kept_selectors[] = $sel;
				}
			}

			if ( ! empty( $kept_selectors ) ) {
				$output .= implode( ',', $kept_selectors ) . '{' . $inner . '}';
			}
		}

		return $output;
	}
}
