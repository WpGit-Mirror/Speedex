<?php
/**
 * Nginx configuration snippet generator for Speedex.
 *
 * @package Speedex
 */

namespace Speedex\Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generates clean, copy-ready Nginx rules for compression, browser cache, and static page cache.
 */
final class NginxConfig {

	/**
	 * Generate an optimized Nginx configuration block based on plugin options.
	 *
	 * @param array<string, mixed> $options {
	 *     Configuration options.
	 *
	 *     @type bool   $compression   Include Gzip compression directives. Default true.
	 *     @type bool   $browser_cache Include static asset browser cache rules. Default true.
	 *     @type bool   $page_cache    Include static page cache try_files rules. Default false.
	 *     @type string $cache_rel_dir Cache directory relative to document root. Default 'wp-content/cache/speedex/pages'.
	 * }
	 * @return string
	 */
	public function generate( array $options = array() ) {
		$compression   = array_key_exists( 'compression', $options ) ? (bool) $options['compression'] : true;
		$browser_cache = array_key_exists( 'browser_cache', $options ) ? (bool) $options['browser_cache'] : true;
		$page_cache    = ! empty( $options['page_cache'] );
		$cache_rel_dir = isset( $options['cache_rel_dir'] ) ? trim( (string) $options['cache_rel_dir'], '/ ' ) : 'wp-content/cache/speedex/pages';

		if ( '' === $cache_rel_dir || 1 !== preg_match( '/^[A-Za-z0-9_\-\/]+$/', $cache_rel_dir ) ) {
			$cache_rel_dir = 'wp-content/cache/speedex/pages';
		}

		$blocks = array(
			'# Speedex Nginx Configuration',
			'# Add these rules inside your server { ... } block and reload Nginx.',
		);

		if ( $compression ) {
			$blocks[] = implode(
				"\n",
				array(
					'gzip on;',
					'gzip_vary on;',
					'gzip_comp_level 6;',
					'gzip_min_length 256;',
					'gzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml font/ttf font/otf font/woff font/woff2;',
				)
			);
		}

		if ( $browser_cache ) {
			$blocks[] = implode(
				"\n",
				array(
					'location ~* \.(?:avif|webp|jpe?g|png|gif|svg|ico|woff2?|ttf|otf)$ {',
					'    expires 1y;',
					'    add_header Cache-Control "public, max-age=31536000, immutable";',
					'    access_log off;',
					'}',
					'',
					'location ~* \.(?:css|js)$ {',
					'    expires 180d;',
					'    add_header Cache-Control "public, max-age=15552000";',
					'    access_log off;',
					'}',
				)
			);
		}

		if ( $page_cache ) {
			$blocks[] = implode(
				"\n",
				array(
					'set $speedex_skip_cache 0;',
					'if ($request_method != GET) { set $speedex_skip_cache 1; }',
					'if ($query_string != "") { set $speedex_skip_cache 1; }',
					'if ($request_uri ~* "/(wp-admin|wp-json|xmlrpc\.php|wp-cron\.php|wp-login\.php)") { set $speedex_skip_cache 1; }',
					'if ($http_cookie ~* "(wordpress_logged_in_|comment_author_|wp-postpass_|woocommerce_items_in_cart|woocommerce_cart_hash|wp_woocommerce_session_)") { set $speedex_skip_cache 1; }',
					'',
					'set $speedex_cache_file "/' . $cache_rel_dir . '/$host$request_uri/index.html";',
					'if ($speedex_skip_cache = 1) { set $speedex_cache_file "/__speedex_bypass__"; }',
					'',
					'location / {',
					'    try_files $speedex_cache_file $uri $uri/ /index.php?$args;',
					'}',
					'',
					'location ~* ^/wp-content/cache/speedex/(pages|hints)/ {',
					'    internal;',
					'}',
					'',
					'location ~* /' . $cache_rel_dir . '/.*\.php$ {',
					'    deny all;',
					'}',
				)
			);
		}

		return implode( "\n\n", $blocks ) . "\n";
	}
}
