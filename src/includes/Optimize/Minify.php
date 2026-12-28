<?php
/**
 * Safe, zero-dependency HTML, CSS, and JS minifiers.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minifies HTML, CSS, and JavaScript safely while preserving sensitive blocks and syntax.
 */
final class Minify {

	/**
	 * Minify an HTML document while preserving pre, textarea, code, script, and style blocks.
	 *
	 * @param string $html Raw HTML markup.
	 * @return string Minified HTML markup.
	 */
	public function minify_html( $html ) {
		$html = (string) $html;
		if ( '' === trim( $html ) ) {
			return $html;
		}

		$placeholders = array();
		$index        = 0;

		// Preserve sensitive blocks verbatim.
		$protected = preg_replace_callback(
			'#<(pre|textarea|code|script|style)\b[^>]*>[\s\S]*?</\1>#i',
			static function ( $matches ) use ( &$placeholders, &$index ) {
				$token                  = '%%SPEEDEX_BLOCK_' . $index . '%%';
				$placeholders[ $token ] = $matches[0];
				++$index;
				return $token;
			},
			$html
		);

		if ( ! is_string( $protected ) ) {
			return $html;
		}

		// Remove standard HTML comments while preserving IE conditional comments.
		$minified = preg_replace( '/<!--(?!\[if|\s*<!)(?:(?!-->)[\s\S])*?-->/', '', $protected );
		if ( ! is_string( $minified ) ) {
			return $html;
		}

		// Collapse redundant whitespace between tags and runs of spaces/newlines.
		$minified = preg_replace( '/>\s+</', '> <', $minified );
		$minified = preg_replace( '/[ \t\r\n]+/', ' ', $minified );
		$minified = trim( (string) $minified );

		if ( ! empty( $placeholders ) ) {
			$minified = strtr( $minified, $placeholders );
		}

		return $minified;
	}

	/**
	 * Minify CSS while preserving strings, calc() spaces, and media query syntax.
	 *
	 * @param string $css Raw CSS source.
	 * @return string Minified CSS source.
	 */
	public function minify_css( $css ) {
		$css = (string) $css;
		if ( '' === trim( $css ) ) {
			return '';
		}

		$strings = array();
		$index   = 0;

		// Protect quoted string literals.
		$safe = preg_replace_callback(
			'/"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/',
			static function ( $matches ) use ( &$strings, &$index ) {
				$token             = '%%SPEEDEX_STR_' . $index . '%%';
				$strings[ $token ] = $matches[0];
				++$index;
				return $token;
			},
			$css
		);

		if ( ! is_string( $safe ) ) {
			return $css;
		}

		// Strip /* ... */ comments (non-important).
		$safe = preg_replace( '#/\*(?!\!)[\s\S]*?\*/#', '', $safe );
		$safe = preg_replace( '/\s+/', ' ', (string) $safe );
		$safe = preg_replace( '/\s*([{}:;,>~])\s*/', '$1', (string) $safe );
		$safe = str_replace( ';}', '}', (string) $safe );
		$safe = preg_replace( '/\band\(/i', 'and (', (string) $safe );
		$safe = trim( (string) $safe );

		if ( ! empty( $strings ) ) {
			$safe = strtr( $safe, $strings );
		}

		return $safe;
	}

	/**
	 * Conservatively minify JavaScript without breaking strings or ASI.
	 *
	 * @param string $js Raw JavaScript source.
	 * @return string Minified JavaScript source.
	 */
	public function minify_js( $js ) {
		$js = (string) $js;
		if ( '' === trim( $js ) ) {
			return '';
		}

		$strings = array();
		$index   = 0;

		// Protect single, double, and template-literal strings.
		$safe = preg_replace_callback(
			'/`(?:\\\\.|[^`\\\\])*`|"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'/',
			static function ( $matches ) use ( &$strings, &$index ) {
				$token             = '%%SPEEDEX_JS_' . $index . '%%';
				$strings[ $token ] = $matches[0];
				++$index;
				return $token;
			},
			$js
		);

		if ( ! is_string( $safe ) ) {
			return $js;
		}

		// Remove block comments and standalone line comments safely.
		$safe = preg_replace( '#/\*(?!\!)[\s\S]*?\*/#', '', $safe );
		$safe = preg_replace( '/^[ \t]*\/\/[^\r\n]*$/m', '', (string) $safe );

		// Collapse horizontal whitespace and remove empty lines.
		$lines = preg_split( '/\r\n|\r|\n/', (string) $safe );
		$out   = array();

		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$trimmed = trim( preg_replace( '/[ \t]+/', ' ', $line ) );
				if ( '' !== $trimmed ) {
					$out[] = $trimmed;
				}
			}
		}

		$result = implode( "\n", $out );

		if ( ! empty( $strings ) ) {
			$result = strtr( $result, $strings );
		}

		return $result;
	}
}
