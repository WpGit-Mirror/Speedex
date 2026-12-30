<?php
/**
 * JavaScript optimization: Defer, Delay until interaction, and Selected Scripts.
 *
 * @package Speedex
 */

namespace Speedex\Optimize;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rewrites eligible <script> tags to improve INP and Total Blocking Time (TBT).
 */
final class ScriptOptimizer {

	/**
	 * Add the defer attribute safely to an external <script> tag.
	 *
	 * @param string             $tag_html Original <script> tag HTML.
	 * @param array<int, string> $excludes URL/snippet substrings to exclude.
	 * @return string Rewritten <script> tag.
	 */
	public function apply_defer( $tag_html, array $excludes = array() ) {
		$tag_html = (string) $tag_html;

		if ( $this->should_skip( $tag_html, $excludes ) ) {
			return $tag_html;
		}

		if ( 1 !== preg_match( '/\bsrc\s*=/i', $tag_html ) ) {
			return $tag_html;
		}

		if ( 1 === preg_match( '/\b(defer|async)\b/i', $tag_html ) ) {
			return $tag_html;
		}

		if ( 1 === preg_match( '/\btype\s*=\s*["\']module["\']/i', $tag_html ) ) {
			return $tag_html;
		}

		$updated = preg_replace( '/<script\b/i', '<script defer', $tag_html, 1 );

		return is_string( $updated ) ? $updated : $tag_html;
	}

	/**
	 * Delay an eligible <script> tag until first user interaction.
	 *
	 * @param string             $tag_html Original <script> tag HTML.
	 * @param array<int, string> $excludes URL/snippet substrings to exclude.
	 * @return string Rewritten <script> tag.
	 */
	public function apply_delay( $tag_html, array $excludes = array() ) {
		$tag_html = (string) $tag_html;

		if ( $this->should_skip( $tag_html, $excludes ) ) {
			return $tag_html;
		}

		if ( 1 === preg_match( '/\btype\s*=\s*["\']speedex\/delayed-js["\']/i', $tag_html ) ) {
			return $tag_html;
		}

		$updated = $tag_html;

		if ( 1 === preg_match( '/\bsrc\s*=/i', $updated ) ) {
			$updated = (string) preg_replace( '/\bsrc(\s*=)/i', 'data-speedex-src$1', $updated, 1 );
		}

		if ( 1 === preg_match( '/\btype\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $updated ) ) {
			$updated = (string) preg_replace(
				'/\btype\s*=\s*(?:"[^"]*"|\'[^\']*\')/i',
				'type="speedex/delayed-js"',
				$updated,
				1
			);
		} else {
			$updated = (string) preg_replace( '/<script\b/i', '<script type="speedex/delayed-js"', $updated, 1 );
		}

		return $updated;
	}

	/**
	 * Determine whether a script handle is targeted by Selected Scripts delay mode.
	 *
	 * @param string             $handle           Registered script handle.
	 * @param array<int, string> $selected_handles Handles selected by the administrator.
	 * @param string             $scope            Scope: 'home' or 'site'.
	 * @param bool               $is_home          Whether the current page is the front page.
	 * @return bool
	 */
	public function is_selected_for_delay( $handle, array $selected_handles, $scope = 'home', $is_home = true ) {
		$handle = trim( (string) $handle );
		if ( '' === $handle || empty( $selected_handles ) ) {
			return false;
		}

		if ( 'home' === $scope && ! $is_home ) {
			return false;
		}

		return in_array( $handle, $selected_handles, true );
	}

	/**
	 * Determine whether a raw <script> tag matches any configured selected handle or URL fragment.
	 *
	 * @param string             $tag_html Original <script> tag HTML.
	 * @param array<int, string> $selected Handles or partial URL substrings selected by the admin.
	 * @return bool
	 */
	public function matches_selected_tag( $tag_html, array $selected ) {
		if ( empty( $selected ) ) {
			return false;
		}

		foreach ( $selected as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && false !== stripos( $tag_html, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether a <script> tag must be left untouched.
	 *
	 * @param string             $tag_html Original <script> tag HTML.
	 * @param array<int, string> $excludes Exclusion substrings.
	 * @return bool
	 */
	private function should_skip( $tag_html, array $excludes ) {
		if ( false !== stripos( $tag_html, 'data-no-optimize' ) || false !== stripos( $tag_html, 'data-speedex-skip' ) ) {
			return true;
		}

		if ( 1 === preg_match( '/\btype\s*=\s*["\']([^"\']+)["\']/i', $tag_html, $type_match ) ) {
			$script_type = strtolower( trim( (string) $type_match[1] ) );
			if ( ! in_array( $script_type, array( 'text/javascript', 'application/javascript', 'module', 'speedex/delayed-js' ), true ) ) {
				return true;
			}
		}

		foreach ( $excludes as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && false !== stripos( $tag_html, $pattern ) ) {
				return true;
			}
		}

		return false;
	}
}
