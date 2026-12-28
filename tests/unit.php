<?php
/**
 * Standalone unit tests for Speedex core classes (no external dependencies required).
 *
 * Run: php tests/unit.php
 *
 * @package Speedex\Tests
 */

define( 'ABSPATH', dirname( __DIR__ ) . '/src/' );

// Minimal WordPress function stubs for standalone CLI testing.
$speedex_test_options = array();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		global $speedex_test_options;
		return array_key_exists( $option, $speedex_test_options ) ? $speedex_test_options[ $option ] : $default;
	}
}
if ( ! function_exists( 'add_option' ) ) {
	function add_option( $option, $value = '', $deprecated = '', $autoload = 'yes' ) {
		global $speedex_test_options;
		if ( ! array_key_exists( $option, $speedex_test_options ) ) {
			$speedex_test_options[ $option ] = $value;
			return true;
		}
		return false;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $option, $value, $autoload = null ) {
		global $speedex_test_options;
		$speedex_test_options[ $option ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		$url = trim( (string) $url );
		return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : '';
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

require_once dirname( __DIR__ ) . '/src/includes/Settings.php';
require_once dirname( __DIR__ ) . '/src/includes/Server/ServerDetector.php';

$passed = 0;
$failed = 0;

function speedex_assert( $condition, $message ) {
	global $passed, $failed;
	if ( $condition ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

// --- Settings tests ---
$defaults = \Speedex\Settings::defaults();
speedex_assert( is_array( $defaults ) && ! empty( $defaults ), 'Settings::defaults() returns non-empty array' );
speedex_assert( false === $defaults['page_cache'], 'page_cache defaults to false' );
speedex_assert( 'auto' === $defaults['server_mode'], 'server_mode defaults to auto' );
speedex_assert( in_array( 'utm_source', $defaults['cache_ignored_params'], true ), 'utm_source is in default ignored params' );

$sanitized = \Speedex\Settings::sanitize(
	array(
		'page_cache'          => 1,
		'server_mode'         => 'invalid_server',
		'cache_lifespan'      => 99999,
		'lazy_load_exclude_first' => -5,
		'cache_exclude_urls'  => "/cart/\n/no-leading-slash\n/checkout/\n/cart/",
		'preconnect_domains'  => array( 'https://fonts.gstatic.com/foo/bar', 'not-a-url' ),
		'cache_ignored_params' => array( 'utm_source', 'bad param!' ),
		'cdn_url'             => 'https://cdn.example.com',
	)
);

speedex_assert( true === $sanitized['page_cache'], 'bool setting casts truthy to true' );
speedex_assert( 'auto' === $sanitized['server_mode'], 'invalid choice falls back to default' );
speedex_assert( 720 === $sanitized['cache_lifespan'], 'int setting clamped to max 720' );
speedex_assert( 0 === $sanitized['lazy_load_exclude_first'], 'int setting clamped to min 0' );
speedex_assert( array( '/cart/', '/checkout/' ) === $sanitized['cache_exclude_urls'], 'uri list rejects invalid & deduplicates' );
speedex_assert( array( 'https://fonts.gstatic.com' ) === $sanitized['preconnect_domains'], 'origin list normalizes to scheme://host' );
speedex_assert( array( 'utm_source' ) === $sanitized['cache_ignored_params'], 'param list rejects invalid characters' );
speedex_assert( 'https://cdn.example.com' === $sanitized['cdn_url'], 'valid CDN URL preserved' );

$settings = new \Speedex\Settings();
$settings->ensure_defaults();
speedex_assert( 'auto' === $settings->get( 'server_mode' ), 'Settings::get() reads default value' );
$settings->update( array( 'minify_css' => true, 'server_mode' => 'litespeed' ) );
speedex_assert( true === $settings->get( 'minify_css' ), 'Settings::update() persists minify_css' );
speedex_assert( 'litespeed' === $settings->get( 'server_mode' ), 'Settings::update() persists server_mode' );

// --- ServerDetector tests ---
$detector = new \Speedex\Server\ServerDetector();
speedex_assert( 'litespeed' === $detector->detect( 'LiteSpeed' ), 'detects LiteSpeed' );
speedex_assert( 'litespeed' === $detector->detect( 'OpenLiteSpeed/1.7' ), 'detects OpenLiteSpeed' );
speedex_assert( 'apache' === $detector->detect( 'Apache/2.4.57 (Unix)' ), 'detects Apache' );
speedex_assert( 'nginx' === $detector->detect( 'nginx/1.24.0' ), 'detects Nginx' );
speedex_assert( 'iis' === $detector->detect( 'Microsoft-IIS/10.0' ), 'detects IIS' );
speedex_assert( 'other' === $detector->detect( 'Caddy' ), 'returns other for unknown server' );

speedex_assert( 'nginx' === $detector->resolve_mode( 'auto', 'nginx/1.24.0' ), 'auto mode resolves detected nginx' );
speedex_assert( 'php' === $detector->resolve_mode( 'auto', 'Caddy' ), 'auto mode falls back to php for unknown server' );
speedex_assert( 'apache' === $detector->resolve_mode( 'apache', 'nginx/1.24.0' ), 'explicit mode overrides detection' );
speedex_assert( 'Apache' === $detector->get_label( 'apache' ), 'get_label returns Apache label' );

$obj_cache = $detector->detect_object_cache();
speedex_assert( is_array( $obj_cache ) && array_key_exists( 'redis_ext', $obj_cache ), 'detect_object_cache returns structured array' );

echo "UNIT TESTS: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
