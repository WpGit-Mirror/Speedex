<?php
/**
 * Smart CSS and JS asset combiner with exclusion filtering.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Combines eligible CSS and JS payloads safely to reduce HTTP requests.
 */
final class Combine {

	/**
	 * Minifier instance.
	 *
	 * @var Minify
	 */
	private $minify;

	/**
	 * Constructor.
	 *
	 * @param Minify|null $minify Optional Minify instance.
	 */
	public function __construct( Minify $minify = null ) {
		$this->minify = null === $minify ? new Minify() : $minify;
	}

	/**
	 * Check whether an asset identifier/URL matches any exclusion pattern.
	 *
	 * @param string             $asset    Asset handle or URL.
	 * @param array<int, string> $excludes Exclusion substrings.
	 * @return bool
	 */
	public function is_excluded( $asset, array $excludes ) {
		$asset = (string) $asset;
		if ( '' === $asset ) {
			return true;
		}

		foreach ( $excludes as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && false !== stripos( $asset, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Combine CSS assets while keeping excluded entries separate.
	 *
	 * @param array<int, array<string, string>> $items        List of [ 'id' => ..., 'content' => ... ].
	 * @param array<int, string>                $excludes     Exclusion substrings.
	 * @param bool                              $should_minify Whether to minify combined CSS.
	 * @return array<string, mixed> { 'combined' => string, 'included' => string[], 'skipped' => string[] }
	 */
	public function combine_css( array $items, array $excludes = array(), $should_minify = true ) {
		$charsets = array();
		$imports  = array();
		$chunks   = array();
		$included = array();
		$skipped  = array();

		foreach ( $items as $item ) {
			$id      = isset( $item['id'] ) ? (string) $item['id'] : '';
			$content = isset( $item['content'] ) ? (string) $item['content'] : '';

			if ( $this->is_excluded( $id, $excludes ) || '' === trim( $content ) ) {
				if ( '' !== $id ) {
					$skipped[] = $id;
				}
				continue;
			}

			// Hoist @charset and @import declarations to preserve valid CSS ordering.
			if ( preg_match_all( '/@charset\s+[^;]+;/i', $content, $c_matches ) ) {
				foreach ( $c_matches[0] as $rule ) {
					if ( ! in_array( $rule, $charsets, true ) ) {
						$charsets[] = $rule;
					}
				}
				$content = preg_replace( '/@charset\s+[^;]+;/i', '', $content );
			}

			if ( preg_match_all( '/@import\s+[^;]+;/i', (string) $content, $i_matches ) ) {
				foreach ( $i_matches[0] as $rule ) {
					if ( ! in_array( $rule, $imports, true ) ) {
						$imports[] = $rule;
					}
				}
				$content = preg_replace( '/@import\s+[^;]+;/i', '', (string) $content );
			}

			$chunk = $should_minify ? $this->minify->minify_css( (string) $content ) : trim( (string) $content );
			if ( '' !== $chunk ) {
				$chunks[]   = $chunk;
				$included[] = $id;
			}
		}

		$prefix = array_merge( array_slice( $charsets, 0, 1 ), $imports );
		$all    = array_merge( $prefix, $chunks );

		return array(
			'combined' => implode( $should_minify ? '' : "\n", $all ),
			'included' => $included,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Combine JS assets with safe semicolon boundaries while skipping excluded entries.
	 *
	 * @param array<int, array<string, string>> $items         List of [ 'id' => ..., 'content' => ... ].
	 * @param array<int, string>                $excludes      Exclusion substrings.
	 * @param bool                              $should_minify Whether to minify combined JS.
	 * @return array<string, mixed> { 'combined' => string, 'included' => string[], 'skipped' => string[] }
	 */
	public function combine_js( array $items, array $excludes = array(), $should_minify = true ) {
		$chunks   = array();
		$included = array();
		$skipped  = array();

		foreach ( $items as $item ) {
			$id      = isset( $item['id'] ) ? (string) $item['id'] : '';
			$content = isset( $item['content'] ) ? (string) $item['content'] : '';

			if ( $this->is_excluded( $id, $excludes ) || '' === trim( $content ) ) {
				if ( '' !== $id ) {
					$skipped[] = $id;
				}
				continue;
			}

			$chunk = $should_minify ? $this->minify->minify_js( $content ) : trim( $content );
			if ( '' !== $chunk ) {
				$chunks[]   = rtrim( $chunk, "; \t\r\n" ) . ';';
				$included[] = $id;
			}
		}

		return array(
			'combined' => implode( "\n", $chunks ),
			'included' => $included,
			'skipped'  => $skipped,
		);
	}
}
