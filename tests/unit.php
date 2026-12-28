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
require_once dirname( __DIR__ ) . '/src/includes/Server/LiteSpeedHeaders.php';
require_once dirname( __DIR__ ) . '/src/includes/Server/HtaccessManager.php';
require_once dirname( __DIR__ ) . '/src/includes/Server/NginxConfig.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/Rules.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/PageFile.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/Store.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/Purge.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/Preload.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/Installer.php';
require_once dirname( __DIR__ ) . '/src/includes/PageCache/PageCacheManager.php';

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
		'cache_exclude_urls'  => "/cart/\nno-leading-slash\n/checkout/\n/cart/",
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

// --- LiteSpeedHeaders tests ---
$ls = new \Speedex\Server\LiteSpeedHeaders();

$ls_settings = new \Speedex\Settings();
$ls_settings->update( array( 'page_cache' => false, 'server_mode' => 'litespeed' ) );
speedex_assert( false === $ls->is_active( $detector, $ls_settings, 'LiteSpeed' ), 'LiteSpeedHeaders inactive when page_cache disabled' );

$ls_settings->update( array( 'page_cache' => true, 'server_mode' => 'auto' ) );
speedex_assert( true === $ls->is_active( $detector, $ls_settings, 'OpenLiteSpeed/1.7' ), 'LiteSpeedHeaders active on auto-detected OpenLiteSpeed' );
speedex_assert( false === $ls->is_active( $detector, $ls_settings, 'nginx/1.24.0' ), 'LiteSpeedHeaders inactive on Nginx in auto mode' );

speedex_assert( 'public,max-age=36000' === $ls->build_cache_control( true, 36000, true ), 'builds public cache-control header' );
speedex_assert( 'private,max-age=1800,esi=on' === $ls->build_cache_control( true, 1800, false, array( 'esi=on', 'bad directive!' ) ), 'builds private cache-control with valid extra directive' );
speedex_assert( 'no-cache' === $ls->build_cache_control( false, 36000, true ), 'builds no-cache when not cacheable' );
speedex_assert( 'no-cache' === $ls->build_cache_control( true, 0, true ), 'builds no-cache when ttl <= 0' );

speedex_assert( 'spx_front,spx_post_42' === $ls->build_tag_header( array( 'front', 'spx_post_42', 'front', 'bad tag!' ) ), 'builds deduplicated prefixed tag header' );
speedex_assert( '*' === $ls->build_purge_header( array(), true, false ), 'builds purge all header' );
speedex_assert( 'stale,*' === $ls->build_purge_header( array(), true, true ), 'builds stale purge all header' );
speedex_assert( 'stale,tag=spx_post_10,tag=spx_front' === $ls->build_purge_header( array( 'post_10', 'front' ), false, true ), 'builds targeted stale purge header' );
speedex_assert( '' === $ls->build_purge_header( array( 'bad tag!' ), false, true ), 'returns empty purge header when no valid tags' );
speedex_assert( 'cookie=wp_lang,env=is_mobile' === $ls->build_vary_header( array( 'wp_lang', 'bad cookie!' ), array( 'is_mobile' ) ), 'builds valid vary header' );

$resp_headers = $ls->get_response_headers(
	array(
		'cacheable'   => true,
		'ttl_seconds' => 3600,
		'is_public'   => true,
		'tags'        => array( 'all', 'front' ),
		'cookies'     => array( 'woocommerce_items_in_cart' ),
	)
);
speedex_assert( 'public,max-age=3600' === $resp_headers['X-LiteSpeed-Cache-Control'], 'response headers include cache-control' );
speedex_assert( 'spx_all,spx_front' === $resp_headers['X-LiteSpeed-Tag'], 'response headers include tags' );
speedex_assert( 'cookie=woocommerce_items_in_cart' === $resp_headers['X-LiteSpeed-Vary'], 'response headers include vary' );

// --- HtaccessManager tests ---
$ht = new \Speedex\Server\HtaccessManager();
$empty_block = $ht->build_block( array() );
speedex_assert( '' === $empty_block, 'HtaccessManager returns empty block when no options enabled' );

$full_block = $ht->build_block(
	array(
		'compression'   => true,
		'browser_cache' => true,
		'page_cache'    => true,
	)
);
speedex_assert( false !== strpos( $full_block, '# BEGIN Speedex' ), 'htaccess block contains start marker' );
speedex_assert( false !== strpos( $full_block, '# END Speedex' ), 'htaccess block contains end marker' );
speedex_assert( false !== strpos( $full_block, 'mod_deflate.c' ), 'htaccess block contains gzip rules' );
speedex_assert( false !== strpos( $full_block, 'mod_expires.c' ), 'htaccess block contains expires rules' );
speedex_assert( false !== strpos( $full_block, 'woocommerce_items_in_cart' ), 'htaccess page cache skips WooCommerce cart cookie' );

$wp_rules = "# BEGIN WordPress\nRewriteEngine On\n# END WordPress\n";
$injected = $ht->inject_block( $wp_rules, $full_block );
speedex_assert( 0 === strpos( $injected, '# BEGIN Speedex' ), 'inject_block prepends Speedex block' );
speedex_assert( false !== strpos( $injected, '# BEGIN WordPress' ), 'inject_block preserves WordPress rules' );

$replaced = $ht->inject_block( $injected, $ht->build_block( array( 'compression' => true ) ) );
speedex_assert( 1 === substr_count( $replaced, '# BEGIN Speedex' ), 'inject_block replaces existing Speedex block without duplicating' );
speedex_assert( false === strpos( $replaced, 'mod_expires.c' ), 'replaced block drops disabled rules' );

$removed = $ht->remove_block( $injected );
speedex_assert( false === strpos( $removed, '# BEGIN Speedex' ), 'remove_block strips Speedex block' );
speedex_assert( false !== strpos( $removed, '# BEGIN WordPress' ), 'remove_block preserves WordPress rules' );

// --- NginxConfig tests ---
$nginx = new \Speedex\Server\NginxConfig();
$nginx_conf = $nginx->generate(
	array(
		'compression'   => true,
		'browser_cache' => true,
		'page_cache'    => true,
	)
);
speedex_assert( false !== strpos( $nginx_conf, 'gzip on;' ), 'Nginx config includes gzip' );
speedex_assert( false !== strpos( $nginx_conf, 'expires 1y;' ), 'Nginx config includes browser cache' );
speedex_assert( false !== strpos( $nginx_conf, 'try_files $speedex_cache_file' ), 'Nginx config includes page cache try_files' );
speedex_assert( false !== strpos( $nginx_conf, 'deny all;' ), 'Nginx config denies PHP execution in cache dir' );

// --- PageCache Rules tests ---
$rules = new \Speedex\PageCache\Rules();
speedex_assert(
	true === $rules->is_cacheable_request(
		array(
			'method'         => 'GET',
			'uri'            => '/sample-page/?utm_source=google&fbclid=123',
			'query'          => array( 'utm_source' => 'google', 'fbclid' => '123' ),
			'ignored_params' => array( 'utm_source', 'fbclid' ),
		)
	),
	'allows GET request with only ignored tracking params'
);
speedex_assert(
	false === $rules->is_cacheable_request( array( 'method' => 'POST', 'uri' => '/' ) ),
	'rejects POST requests'
);
speedex_assert(
	false === $rules->is_cacheable_request( array( 'method' => 'GET', 'uri' => '/wp-json/wp/v2/posts' ) ),
	'rejects REST API requests'
);
speedex_assert(
	false === $rules->is_cacheable_request(
		array(
			'method'  => 'GET',
			'uri'     => '/shop/',
			'cookies' => array( 'woocommerce_items_in_cart' => '1' ),
		)
	),
	'rejects WooCommerce cart cookie requests'
);
speedex_assert(
	false === $rules->is_cacheable_request(
		array(
			'method'       => 'GET',
			'uri'          => '/checkout/step-2/',
			'exclude_urls' => array( '/checkout/' ),
		)
	),
	'rejects excluded URL prefix'
);
speedex_assert(
	false === $rules->is_cacheable_request(
		array(
			'method' => 'GET',
			'uri'    => '/search/?s=cache',
			'query'  => array( 's' => 'cache' ),
		)
	),
	'rejects meaningful query strings'
);
speedex_assert( true === $rules->is_mobile( 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)' ), 'detects mobile user agent' );
speedex_assert( false === $rules->is_mobile( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' ), 'detects desktop user agent' );

// --- PageCache PageFile tests ---
$pf = new \Speedex\PageCache\PageFile();
speedex_assert(
	'/cache/speedex/pages/https/example.com/blog/post-1/index.html' === $pf->path_for_request( '/cache/speedex', 'EXAMPLE.COM:443', '/blog/post-1/?utm_source=x', false, true ),
	'resolves normalized desktop HTTPS cache path'
);
speedex_assert(
	'/cache/speedex/pages/http/example.com/index-mobile.html' === $pf->path_for_request( '/cache/speedex', 'example.com', '/', true, false ),
	'resolves mobile HTTP home cache path'
);
speedex_assert(
	'' === $pf->path_for_request( '/cache/speedex', '../evil', '/', false, true ),
	'rejects traversal host'
);
speedex_assert(
	'/cache/speedex/pages/https/example.com/etc/passwd/index.html' === $pf->path_for_request( '/cache/speedex', 'example.com', '/../../etc/passwd', false, true ),
	'strips dot-dot segments from URI path'
);

// --- PageCache Installer tests ---
$installer = new \Speedex\PageCache\Installer();
$dropin_code = $installer->build_dropin( '/tmp/cache/speedex', 3600 );
speedex_assert( true === $installer->is_speedex_dropin( $dropin_code ), 'detects Speedex drop-in ownership marker' );
speedex_assert( false === $installer->is_speedex_dropin( "<?php // another cache plugin\n" ), 'rejects foreign drop-in' );
speedex_assert( false !== strpos( $dropin_code, 'X-Speedex-Cache: HIT' ), 'drop-in emits HIT header' );
speedex_assert( false !== strpos( $dropin_code, 'Content-Encoding: gzip' ), 'drop-in supports pre-compressed gzip' );

// --- PageCacheManager tests ---
$pcm = new \Speedex\PageCache\PageCacheManager( new \Speedex\Settings() );
speedex_assert( true === $pcm->can_cache_response( '<!doctype html><html><body>Hello</body></html>', 200 ), 'accepts valid 200 HTML response' );
speedex_assert( false === $pcm->can_cache_response( '<!doctype html><html><body>Missing</body></html>', 404 ), 'rejects non-200 response' );
speedex_assert( false === $pcm->can_cache_response( '{"ok":true}', 200 ), 'rejects JSON response body' );
speedex_assert( false === $pcm->can_cache_response( '', 200 ), 'rejects empty response body' );
speedex_assert( false === $pcm->is_dynamic_woocommerce_page(), 'returns false when WooCommerce conditionals unavailable' );

echo "UNIT TESTS: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
