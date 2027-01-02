<?php
/**
 * Request cacheability rules and query normalization.
 *
 * @package Speedex
 */

namespace Speedex\PageCache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates whether an HTTP request is eligible for static page caching.
 */
final class Rules {

	/**
	 * Built-in safe numeric pagination query parameter names allowed in page cache.
	 */
	const PAGINATION_PARAMS = array( 'pg', 'page', 'paged', 'product-page', 'cpage' );

	/**
	 * Built-in cookie prefixes that always bypass public page caching.
	 */
	const BYPASS_COOKIE_PREFIXES = array(
		'wordpress_logged_in_',
		'comment_author_',
		'wp-postpass_',
		'wp-resetpass-',
		'woocommerce_items_in_cart',
		'woocommerce_cart_hash',
		'wp_woocommerce_session_',
	);

	/**
	 * Built-in path prefixes that never get cached.
	 */
	const BYPASS_PATH_PREFIXES = array(
		'/wp-admin',
		'/wp-login.php',
		'/wp-activate.php',
		'/wp-cron.php',
		'/xmlrpc.php',
		'/wp-json',
	);

	/**
	 * Determine whether a request context is eligible for page caching.
	 *
	 * @param array<string, mixed> $context {
	 *     Normalized request context.
	 *
	 *     @type string             $method              HTTP method. Default 'GET'.
	 *     @type string             $uri                 Request URI (path + optional query).
	 *     @type array<string,str>  $query               Parsed query parameters.
	 *     @type array<string,str>  $cookies             Request cookies.
	 *     @type string             $user_agent          HTTP User-Agent header.
	 *     @type array<int,string>  $ignored_params      Query parameters to ignore.
	 *     @type array<int,string>  $exclude_urls        Excluded URI prefixes.
	 *     @type array<int,string>  $exclude_cookies     Extra cookie prefixes to bypass.
	 *     @type array<int,string>  $exclude_user_agents User-Agent substrings to bypass.
	 * }
	 * @return bool
	 */
	public function is_cacheable_request( array $context ) {
		$method = isset( $context['method'] ) ? strtoupper( (string) $context['method'] ) : 'GET';
		if ( 'GET' !== $method ) {
			return false;
		}

		$uri = isset( $context['uri'] ) ? (string) $context['uri'] : '/';
		if ( substr_count( $uri, '&' ) > 100 ) {
			return false;
		}
		$path = $this->extract_path( $uri );

		foreach ( self::BYPASS_PATH_PREFIXES as $prefix ) {
			if ( 0 === stripos( $path, $prefix ) ) {
				return false;
			}
		}

		$exclude_urls = isset( $context['exclude_urls'] ) && is_array( $context['exclude_urls'] )
			? $context['exclude_urls']
			: array();
		foreach ( $exclude_urls as $pattern ) {
			$pattern = trim( (string) $pattern );
			if ( '' !== $pattern && 0 === strpos( $path, $pattern ) ) {
				return false;
			}
		}

		$query             = isset( $context['query'] ) && is_array( $context['query'] ) ? $context['query'] : array();
		$ignored_params    = isset( $context['ignored_params'] ) && is_array( $context['ignored_params'] )
			? $context['ignored_params']
			: array();
		$pagination_params = isset( $context['pagination_params'] ) && is_array( $context['pagination_params'] )
			? $context['pagination_params']
			: self::PAGINATION_PARAMS;
		$meaningful        = $this->normalize_query( $query, $ignored_params );
		if ( ! empty( $meaningful ) && ! $this->is_allowed_pagination_query( $meaningful, $pagination_params ) ) {
			return false;
		}

		$cookies         = isset( $context['cookies'] ) && is_array( $context['cookies'] ) ? $context['cookies'] : array();
		$extra_cookies   = isset( $context['exclude_cookies'] ) && is_array( $context['exclude_cookies'] )
			? $context['exclude_cookies']
			: array();
		$cookie_prefixes = array_merge( self::BYPASS_COOKIE_PREFIXES, $extra_cookies );

		foreach ( array_keys( $cookies ) as $cookie_name ) {
			$cookie_name = (string) $cookie_name;
			foreach ( $cookie_prefixes as $prefix ) {
				$prefix = trim( (string) $prefix );
				if ( '' !== $prefix && 0 === strpos( $cookie_name, $prefix ) ) {
					return false;
				}
			}
		}

		$user_agent = isset( $context['user_agent'] ) ? (string) $context['user_agent'] : '';
		$exclude_ua = isset( $context['exclude_user_agents'] ) && is_array( $context['exclude_user_agents'] )
			? $context['exclude_user_agents']
			: array();
		if ( '' !== $user_agent && ! empty( $exclude_ua ) ) {
			foreach ( $exclude_ua as $ua_fragment ) {
				$ua_fragment = trim( (string) $ua_fragment );
				if ( '' !== $ua_fragment && false !== stripos( $user_agent, $ua_fragment ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Return true when every query parameter is a safe positive-integer pagination arg.
	 *
	 * @param array<string, mixed>    $query             Normalized meaningful query arguments.
	 * @param array<int, string>|null $pagination_params Optional allowed pagination parameter names.
	 * @return bool
	 */
	public function is_allowed_pagination_query( array $query, array $pagination_params = null ) {
		if ( empty( $query ) ) {
			return false;
		}

		$allowed_raw = null === $pagination_params ? self::PAGINATION_PARAMS : $pagination_params;
		$allowed     = array();
		foreach ( $allowed_raw as $name ) {
			$clean = strtolower( trim( (string) $name ) );
			if ( '' !== $clean ) {
				$allowed[] = $clean;
			}
		}
		if ( empty( $allowed ) ) {
			return false;
		}

		foreach ( $query as $key => $value ) {
			$lower_key = strtolower( (string) $key );
			if ( ! in_array( $lower_key, $allowed, true ) ) {
				return false;
			}
			if ( ! is_scalar( $value ) || 1 !== preg_match( '/^[1-9][0-9]{0,3}$/', (string) $value ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Remove ignored tracking parameters and sort remaining query arguments.
	 *
	 * @param array<string, mixed> $query          Raw query parameters.
	 * @param array<int, string>   $ignored_params Parameter names to ignore.
	 * @return array<string, mixed>
	 */
	public function normalize_query( array $query, array $ignored_params = array() ) {
		if ( empty( $query ) ) {
			return array();
		}

		$ignored_lower = array();
		foreach ( $ignored_params as $param ) {
			$clean = strtolower( trim( (string) $param ) );
			if ( '' !== $clean ) {
				$ignored_lower[] = $clean;
			}
		}

		$result = array();
		foreach ( $query as $key => $value ) {
			$lower_key = strtolower( (string) $key );
			if ( in_array( $lower_key, $ignored_lower, true ) ) {
				continue;
			}
			$result[ $key ] = $value;
		}

		ksort( $result );

		return $result;
	}

	/**
	 * Detect whether a User-Agent string corresponds to a mobile device.
	 *
	 * @param string $user_agent HTTP User-Agent string.
	 * @return bool
	 */
	public function is_mobile( $user_agent ) {
		$ua = (string) $user_agent;
		if ( '' === $ua ) {
			return false;
		}

		return 1 === preg_match( '/Mobile|Android|Silk\/|Kindle|BlackBerry|Opera Mini|Opera Mobi|iPhone|iPod/i', $ua );
	}

	/**
	 * Extract only the path component from a request URI.
	 *
	 * @param string $uri Request URI.
	 * @return string
	 */
	private function extract_path( $uri ) {
		$pos = strpos( $uri, '?' );
		$raw = false === $pos ? $uri : substr( $uri, 0, $pos );

		return '' === $raw ? '/' : $raw;
	}
}
