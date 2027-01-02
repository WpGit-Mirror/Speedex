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
require_once dirname( __DIR__ ) . '/src/includes/Optimize/Minify.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/Combine.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/UsedCss.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/ScriptOptimizer.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/FontsAndHints.php';
require_once dirname( __DIR__ ) . '/src/includes/Media/LazyLoad.php';
require_once dirname( __DIR__ ) . '/src/includes/Media/LcpOptimizer.php';
require_once dirname( __DIR__ ) . '/src/includes/Media/ClsOptimizer.php';
require_once dirname( __DIR__ ) . '/src/includes/Media/CdnAndModernImages.php';
require_once dirname( __DIR__ ) . '/src/includes/Media/ImageConverter.php';
require_once dirname( __DIR__ ) . '/src/includes/Tools/DatabaseOptimizer.php';
require_once dirname( __DIR__ ) . '/src/includes/Tools/OrphanTablesScanner.php';
require_once dirname( __DIR__ ) . '/src/includes/Tools/DatabaseBackup.php';
require_once dirname( __DIR__ ) . '/src/includes/Tools/Tweaks.php';
require_once dirname( __DIR__ ) . '/src/includes/Tools/ObjectCacheStatus.php';
require_once dirname( __DIR__ ) . '/src/includes/Admin/AdminPage.php';
require_once dirname( __DIR__ ) . '/src/includes/Admin/AdminBar.php';
require_once dirname( __DIR__ ) . '/src/includes/Admin/PresetsAndTransfer.php';
require_once dirname( __DIR__ ) . '/src/includes/Admin/ConflictNotice.php';
require_once dirname( __DIR__ ) . '/src/includes/Admin/SiteAnalyzer.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/ArtifactCache.php';
require_once dirname( __DIR__ ) . '/src/includes/Optimize/HtmlPipeline.php';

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
speedex_assert( 65 === count( $defaults['cache_ignored_params'] ) && in_array( 'mtm_source', $defaults['cache_ignored_params'], true ) && in_array( 'gad_campaignid', $defaults['cache_ignored_params'], true ) && in_array( '_kx', $defaults['cache_ignored_params'], true ) && ! in_array( 'ao_noptimize', $defaults['cache_ignored_params'], true ) && ! in_array( 'pp', $defaults['cache_ignored_params'], true ), 'default_ignored_params includes 65 safe tracking params and excludes risky ones' );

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
speedex_assert( false !== strpos( $dropin_code, 'X-Speedex-Cache: ' ) && false !== strpos( $dropin_code, "'HIT'" ) && false !== strpos( $dropin_code, "'STALE'" ), 'drop-in emits HIT/STALE cache header' );
speedex_assert( false !== strpos( $dropin_code, 'Content-Encoding: gzip' ), 'drop-in supports pre-compressed gzip' );

// --- PageCacheManager tests ---
$pcm = new \Speedex\PageCache\PageCacheManager( new \Speedex\Settings() );
speedex_assert( true === $pcm->can_cache_response( '<!doctype html><html><body>Hello</body></html>', 200 ), 'accepts valid 200 HTML response' );
speedex_assert( false === $pcm->can_cache_response( '<!doctype html><html><body>Missing</body></html>', 404 ), 'rejects non-200 response' );
speedex_assert( false === $pcm->can_cache_response( '{"ok":true}', 200 ), 'rejects JSON response body' );
speedex_assert( false === $pcm->can_cache_response( '', 200 ), 'rejects empty response body' );
speedex_assert( false === $pcm->is_dynamic_woocommerce_page(), 'returns false when WooCommerce conditionals unavailable' );

// --- Optimize Minify tests ---
$minify = new \Speedex\Optimize\Minify();
$html_in = "<!doctype html>\n<html>\n  <!-- comment -->\n  <body>\n    <p>Hello   world</p>\n    <pre>keep   spaces\n  here</pre>\n  </body>\n</html>";
$html_out = $minify->minify_html( $html_in );
speedex_assert( false === strpos( $html_out, '<!-- comment -->' ), 'minify_html strips standard comments' );
speedex_assert( false !== strpos( $html_out, "<pre>keep   spaces\n  here</pre>" ), 'minify_html preserves pre block whitespace' );

$css_in = "/* header */ body { color: #fff; background: #000; }\n@media screen and (min-width: 768px) { .a { content: \"a : b\"; } }";
$css_out = $minify->minify_css( $css_in );
speedex_assert( false === strpos( $css_out, '/* header */' ), 'minify_css removes comments' );
speedex_assert( false !== strpos( $css_out, 'and (min-width:768px)' ), 'minify_css preserves media query space after and' );
speedex_assert( false !== strpos( $css_out, '"a : b"' ), 'minify_css preserves string literal contents' );
speedex_assert( false !== strpos( $css_out, 'background:#000}' ), 'minify_css drops trailing semicolon before brace' );

$js_in = "/* block */\n// line comment\nconst url = \"https://example.com\";\nfunction hi() {   return   1; }\n";
$js_out = $minify->minify_js( $js_in );
speedex_assert( false === strpos( $js_out, '/* block */' ), 'minify_js removes block comments' );
speedex_assert( false === strpos( $js_out, '// line comment' ), 'minify_js removes standalone line comments' );
speedex_assert( false !== strpos( $js_out, '"https://example.com"' ), 'minify_js preserves URLs inside strings' );

// --- Optimize Combine tests ---
$combine = new \Speedex\Optimize\Combine( $minify );
$css_combined = $combine->combine_css(
	array(
		array( 'id' => 'theme.css', 'content' => '@import url("a.css"); body { margin: 0; }' ),
		array( 'id' => 'skip-me.css', 'content' => '.skip { color: red; }' ),
		array( 'id' => 'extra.css', 'content' => '.x { padding: 4px; }' ),
	),
	array( 'skip-me' ),
	true
);
speedex_assert( array( 'theme.css', 'extra.css' ) === $css_combined['included'], 'combine_css includes eligible stylesheets' );
speedex_assert( array( 'skip-me.css' ) === $css_combined['skipped'], 'combine_css skips excluded stylesheet' );
speedex_assert( 0 === strpos( $css_combined['combined'], '@import url("a.css");' ), 'combine_css hoists @import rules to top' );

$js_combined = $combine->combine_js(
	array(
		array( 'id' => 'a.js', 'content' => 'const a = 1' ),
		array( 'id' => 'jquery.js', 'content' => 'window.jQ = true;' ),
		array( 'id' => 'b.js', 'content' => 'const b = 2' ),
	),
	array( 'jquery' ),
	true
);
speedex_assert( array( 'a.js', 'b.js' ) === $js_combined['included'], 'combine_js includes eligible scripts' );
speedex_assert( array( 'jquery.js' ) === $js_combined['skipped'], 'combine_js skips excluded script' );
speedex_assert( "const a = 1;\nconst b = 2;" === $js_combined['combined'], 'combine_js separates scripts with semicolons' );

// --- Optimize UsedCss tests ---
$rucss = new \Speedex\Optimize\UsedCss();
$sample_html = '<html><body><header id="top" class="hero"><h1 class="title">Speed</h1></header></body></html>';
$sample_css = '
	.hero { padding: 20px; }
	.unused-card { color: red; }
	.force-keep { display: block; }
	#top:hover { opacity: 0.9; }
	@media (min-width: 768px) { .title { font-size: 2rem; } .gone { display: none; } }
	@font-face { font-family: "Test"; src: url(t.woff2); }
';
$pruned = $rucss->prune_css( $sample_css, $sample_html, array( '.force-keep' ) );
speedex_assert( false !== strpos( $pruned, '.hero{' ), 'UsedCss keeps used class' );
speedex_assert( false === strpos( $pruned, '.unused-card' ), 'UsedCss drops unused class' );
speedex_assert( false !== strpos( $pruned, '.force-keep{' ), 'UsedCss preserves safelisted selector' );
speedex_assert( false !== strpos( $pruned, '#top:hover{' ), 'UsedCss keeps used ID with pseudo-class' );
speedex_assert( false !== strpos( $pruned, '.title{' ) && false === strpos( $pruned, '.gone' ), 'UsedCss prunes inside @media blocks' );
speedex_assert( false !== strpos( $pruned, '@font-face{' ), 'UsedCss preserves @font-face rules' );

$link_tag = '<link rel="stylesheet" href="https://example.com/theme.css">';
speedex_assert( false !== strpos( $rucss->rewrite_stylesheet_tag( $link_tag, 'async' ), 'rel="preload"' ), 'rewrite async converts to preload' );
speedex_assert( false !== strpos( $rucss->rewrite_stylesheet_tag( $link_tag, 'delay' ), 'data-speedex-href=' ), 'rewrite delay defers href' );
speedex_assert( '' === $rucss->rewrite_stylesheet_tag( $link_tag, 'remove' ), 'rewrite remove drops stylesheet tag' );
speedex_assert( $link_tag === $rucss->rewrite_stylesheet_tag( $link_tag, 'remove', array( 'theme.css' ) ), 'rewrite respects exclusions' );

// --- Optimize ScriptOptimizer tests ---
$scripts = new \Speedex\Optimize\ScriptOptimizer();
$ext_script = '<script src="https://example.com/app.js"></script>';
$deferred = $scripts->apply_defer( $ext_script );
speedex_assert( false !== strpos( $deferred, '<script defer src=' ), 'apply_defer adds defer attribute' );
speedex_assert( $deferred === $scripts->apply_defer( $deferred ), 'apply_defer does not duplicate defer' );
speedex_assert( $ext_script === $scripts->apply_defer( $ext_script, array( 'app.js' ) ), 'apply_defer respects exclusions' );

$json_ld = '<script type="application/ld+json">{"@type":"WebSite"}</script>';
speedex_assert( $json_ld === $scripts->apply_delay( $json_ld ), 'apply_delay skips JSON-LD structured data' );

$delayed = $scripts->apply_delay( $ext_script );
speedex_assert( false !== strpos( $delayed, 'type="speedex/delayed-js"' ), 'apply_delay sets delayed script type' );
speedex_assert( false !== strpos( $delayed, 'data-speedex-src="https://example.com/app.js"' ), 'apply_delay swaps src to data-speedex-src' );

speedex_assert( true === $scripts->is_selected_for_delay( 'analytics', array( 'analytics' ), 'home', true ), 'selected script delays on home when scope=home' );
speedex_assert( false === $scripts->is_selected_for_delay( 'analytics', array( 'analytics' ), 'home', false ), 'selected script skipped off home when scope=home' );
speedex_assert( true === $scripts->is_selected_for_delay( 'analytics', array( 'analytics' ), 'site', false ), 'selected script delays anywhere when scope=site' );

// --- Optimize FontsAndHints tests ---
$fonts = new \Speedex\Optimize\FontsAndHints();
$css_fonts = '@font-face { font-family: "A"; src: url(a.woff2); } @font-face { font-family: "B"; font-display: block; src: url(b.woff2); }';
$swapped = $fonts->ensure_font_display_swap( $css_fonts );
speedex_assert( false !== strpos( $swapped, 'src: url(a.woff2); font-display: swap;' ), 'injects font-display: swap when missing' );
speedex_assert( false !== strpos( $swapped, 'font-display: block;' ), 'preserves explicit font-display declaration' );

$gf_html = '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter"><link rel="stylesheet" href="https://example.com/style.css">';
$no_gf = $fonts->strip_google_fonts( $gf_html );
speedex_assert( false === strpos( $no_gf, 'fonts.googleapis.com' ), 'strips Google Fonts link' );
speedex_assert( false !== strpos( $no_gf, 'example.com/style.css' ), 'preserves local stylesheet link' );

$hints = $fonts->build_resource_hints(
	array( 'https://cdn.example.com/assets', 'https://cdn.example.com/other' ),
	array( 'https://stats.example.com' ),
	array( 'https://example.com/fonts/main.woff2' )
);
speedex_assert( 3 === count( $hints ), 'builds deduplicated resource hints' );
speedex_assert( '<link rel="preconnect" href="https://cdn.example.com" crossorigin>' === $hints[0], 'normalizes preconnect origin' );
speedex_assert( '<link rel="dns-prefetch" href="https://stats.example.com">' === $hints[1], 'builds dns-prefetch hint' );
speedex_assert( false !== strpos( $hints[2], 'type="font/woff2" crossorigin' ), 'builds WOFF2 preload with crossorigin' );

// --- Media LazyLoad tests ---
$lazy = new \Speedex\Media\LazyLoad();
$imgs_html = '<img src="hero.jpg"><img src="second.jpg" srcset="second-2x.jpg 2x"><img class="skip-lazy" src="logo.png">';
$lazy_out = $lazy->lazy_images( $imgs_html, 1 );
speedex_assert( false !== strpos( $lazy_out, '<img src="hero.jpg">' ), 'lazy_images keeps first image eager for LCP' );
speedex_assert( false !== strpos( $lazy_out, 'data-speedex-src="second.jpg"' ), 'lazy_images defers below-the-fold image' );
speedex_assert( false !== strpos( $lazy_out, 'data-speedex-srcset="second-2x.jpg 2x"' ), 'lazy_images defers srcset' );
speedex_assert( false !== strpos( $lazy_out, '<img class="skip-lazy" src="logo.png">' ), 'lazy_images respects skip-lazy class' );

$iframe_html = '<iframe src="https://example.com/map"></iframe>';
speedex_assert( false !== strpos( $lazy->lazy_iframes( $iframe_html ), 'data-speedex-src="https://example.com/map"' ), 'lazy_iframes defers iframe src' );

$yt_html = '<iframe width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>';
$yt_out = $lazy->apply_youtube_facade( $yt_html );
speedex_assert( false !== strpos( $yt_out, 'speedex-yt-facade' ) && false !== strpos( $yt_out, 'dQw4w9WgXcQ' ), 'apply_youtube_facade replaces embed with lightweight facade' );

$bg_html = '<div style="color:#fff; background-image: url(https://example.com/bg.jpg);">Hi</div>';
$bg_out = $lazy->lazy_backgrounds( $bg_html );
speedex_assert( false !== strpos( $bg_out, 'data-speedex-bg="https://example.com/bg.jpg"' ), 'lazy_backgrounds defers inline background-image' );

// --- Media LcpOptimizer tests ---
$lcp = new \Speedex\Media\LcpOptimizer();
$lcp_html = '<img src="https://example.com/icon.png"><img class="wp-post-image" loading="lazy" src="https://example.com/hero.jpg">';
speedex_assert( 'https://example.com/hero.jpg' === $lcp->discover_lcp_image( $lcp_html ), 'discover_lcp_image prioritizes wp-post-image' );

$boosted = $lcp->boost_lcp_image( $lcp_html, 'https://example.com/hero.jpg' );
speedex_assert( false !== strpos( $boosted, 'fetchpriority="high"' ) && false === strpos( $boosted, 'loading="lazy"' ), 'boost_lcp_image sets fetchpriority=high and removes lazy' );

$woo_html = '<div class="woocommerce-product-gallery"><div class="woocommerce-product-gallery__image"><img loading="lazy" src="https://example.com/prod-1.jpg"></div><div class="woocommerce-product-gallery__image"><img loading="lazy" src="https://example.com/prod-2.jpg"></div></div>';
$woo_out = $lcp->boost_product_gallery( $woo_html );
speedex_assert( 1 === substr_count( $woo_out, 'fetchpriority="high"' ), 'boost_product_gallery boosts only first product image' );

$hint = $lcp->build_preload_hint( 'https://example.com/hero.jpg', 'https://example.com/hero-2x.jpg 2x', '100vw' );
speedex_assert( false !== strpos( $hint, 'rel="preload" as="image"' ) && false !== strpos( $hint, 'imagesrcset=' ), 'build_preload_hint includes imagesrcset and fetchpriority' );

// --- Media ClsOptimizer tests ---
$cls = new \Speedex\Media\ClsOptimizer();
$resolver = static function ( $src ) {
	return 'https://example.com/photo.jpg' === $src ? array( 800, 600 ) : null;
};
$cls_html = '<img src="https://example.com/photo.jpg"><img width="100" height="50" src="https://example.com/sized.jpg">';
$cls_out = $cls->add_missing_image_dimensions( $cls_html, $resolver );
speedex_assert( false !== strpos( $cls_out, 'width="800" height="600"' ), 'adds missing width/height on image' );
speedex_assert( 1 === substr_count( $cls_out, 'width="100"' ), 'leaves already-sized image untouched' );

$if_out = $cls->add_missing_iframe_dimensions( '<iframe src="https://example.com/embed"></iframe>', 640, 360 );
speedex_assert( false !== strpos( $if_out, 'width="640" height="360"' ), 'adds fallback dimensions on iframe' );

$ar_out = $cls->inject_aspect_ratio_style( '<img style="max-width:100%" src="a.jpg">', 16, 9 );
speedex_assert( false !== strpos( $ar_out, 'style="max-width:100%;aspect-ratio:16/9;"' ), 'appends aspect-ratio to existing style attribute' );

speedex_assert( null === $cls->resolve_local_dimensions( 'https://external.example.net/a.jpg', 'https://example.com/uploads', '/tmp' ), 'refuses remote image URLs' );

// --- Media CdnAndModernImages tests ---
$modern = new \Speedex\Media\CdnAndModernImages();
$exists = static function ( $url ) {
	return in_array(
		$url,
		array(
			'https://example.com/wp-content/uploads/a.jpg.avif',
			'https://example.com/wp-content/uploads/a.jpg.webp',
			'https://example.com/wp-content/uploads/b.png.webp',
		),
		true
	);
};
$img_html = '<img src="https://example.com/wp-content/uploads/a.jpg"><img src="https://example.com/wp-content/uploads/b.png"><img src="https://example.com/wp-content/uploads/c.jpg">';
$avif_out = $modern->rewrite_modern_images( $img_html, $exists, 'image/avif,image/webp,*/*' );
speedex_assert( false !== strpos( $avif_out, 'a.jpg.avif' ), 'prefers AVIF when accepted and present' );
speedex_assert( false !== strpos( $avif_out, 'b.png.webp' ), 'falls back to WebP when AVIF missing' );
speedex_assert( false !== strpos( $avif_out, 'c.jpg"' ), 'leaves image untouched when no modern sibling exists' );

$no_support = $modern->rewrite_modern_images( $img_html, $exists, 'text/html' );
speedex_assert( $img_html === $no_support, 'leaves images untouched when browser lacks AVIF/WebP Accept' );

$cdn_in = '<img src="https://example.com/wp-content/uploads/a.jpg"><a href="https://example.com/about/">About</a><script src="https://example.com/wp-content/themes/t/skip.js"></script>';
$cdn_out = $modern->rewrite_cdn_urls( $cdn_in, 'https://example.com', 'https://cdn.example.com', \Speedex\Media\CdnAndModernImages::DEFAULT_CDN_DIRS, array( 'skip.js' ) );
speedex_assert( false !== strpos( $cdn_out, 'https://cdn.example.com/wp-content/uploads/a.jpg' ), 'rewrites uploads asset URL to CDN' );
speedex_assert( false !== strpos( $cdn_out, 'href="https://example.com/about/"' ), 'does not rewrite normal page links to CDN' );
speedex_assert( false !== strpos( $cdn_out, 'https://example.com/wp-content/themes/t/skip.js' ), 'respects CDN exclusions' );

// --- Media ImageConverter tests ---
$converter = new \Speedex\Media\ImageConverter();
speedex_assert( true === $converter->is_convertible_file( '/uploads/photo.JPG' ), 'JPG is convertible' );
speedex_assert( true === $converter->is_convertible_file( '/uploads/banner.png' ), 'PNG is convertible' );
speedex_assert( false === $converter->is_convertible_file( '/uploads/manual.webp' ), 'existing WebP is skipped' );
speedex_assert( false === $converter->is_convertible_file( '/uploads/icon.svg' ), 'SVG is skipped' );
speedex_assert( '/uploads/photo.jpg.webp' === $converter->build_target_path( '/uploads/photo.jpg', 'webp' ), 'builds WebP sibling path preserving original' );
speedex_assert( '/uploads/photo.png.avif' === $converter->build_target_path( '/uploads/photo.png', 'avif' ), 'builds AVIF sibling path preserving original' );
speedex_assert( '' === $converter->build_target_path( '/uploads/photo.jpg', 'bmp' ), 'rejects unsupported format' );
speedex_assert( '/var/wp/uploads/2026/12/a.jpg.webp' === $converter->resolve_safe_upload_path( '2026/12/a.jpg.webp', '/var/wp/uploads' ), 'resolves safe upload relative path' );
speedex_assert( '' === $converter->resolve_safe_upload_path( '../../etc/passwd', '/var/wp/uploads' ), 'blocks path traversal on delete' );

$img_settings = \Speedex\Settings::sanitize(
	array(
		'image_convert_auto'        => 1,
		'image_convert_format'      => 'avif',
		'image_convert_quality'     => 150,
		'image_convert_skip_larger' => 1,
	)
);
speedex_assert( true === $img_settings['image_convert_auto'], 'image_convert_auto saved in settings' );
speedex_assert( 'avif' === $img_settings['image_convert_format'], 'image_convert_format accepts avif' );
speedex_assert( 100 === $img_settings['image_convert_quality'], 'image_convert_quality clamped to max 100' );
speedex_assert( true === $img_settings['image_convert_skip_larger'], 'image_convert_skip_larger saved in settings' );

$db_defaults = \Speedex\Settings::defaults();
speedex_assert( false === $db_defaults['db_innodb_enabled'], 'db_innodb_enabled defaults to false (opt-in)' );
speedex_assert( false === $db_defaults['db_orphan_scan_enabled'], 'db_orphan_scan_enabled defaults to false (opt-in)' );
speedex_assert( true === $db_defaults['db_require_backup_confirm'], 'db_require_backup_confirm defaults to true for safety' );

// --- Tools DatabaseOptimizer tests ---
$db_opt = new \Speedex\Tools\DatabaseOptimizer( null, new \Speedex\Settings() );
speedex_assert( true === $db_opt->is_valid_table_identifier( 'wp_posts', 'wp_' ), 'accepts valid prefixed table name' );
speedex_assert( false === $db_opt->is_valid_table_identifier( 'other_posts', 'wp_' ), 'rejects table without WP prefix' );
speedex_assert( false === $db_opt->is_valid_table_identifier( 'wp_posts; DROP TABLE wp_users', 'wp_' ), 'blocks SQL injection in table name' );
speedex_assert( false === $db_opt->supports_innodb(), 'supports_innodb returns false safely when wpdb missing' );
$blocked_conv = $db_opt->convert_tables_to_innodb( array( 'wp_old_table' ), false );
speedex_assert( empty( $blocked_conv['converted'] ) && array( 'wp_old_table' ) === $blocked_conv['skipped'], 'refuses InnoDB conversion without backup confirmation' );

// --- Tools OrphanTablesScanner tests ---
$scanner = new \Speedex\Tools\OrphanTablesScanner( null );
$core_check = $scanner->classify_table( 'wp_posts', 'wp_', array() );
speedex_assert( 'core' === $core_check['status'], 'protects WordPress core table' );

$inactive_check = $scanner->classify_table( 'wp_yoast_indexable', 'wp_', array( 'wordpress-seo' ) );
speedex_assert( 'installed_plugin' === $inactive_check['status'], 'protects installed (even inactive) plugin table' );

$deleted_check = $scanner->classify_table( 'wp_yoast_indexable', 'wp_', array() );
speedex_assert( 'known_deleted' === $deleted_check['status'] && 'wordpress-seo' === $deleted_check['plugin'], 'flags known deleted plugin table' );

$unknown_check = $scanner->classify_table( 'wp_custom_app_logs', 'wp_', array() );
speedex_assert( 'unknown' === $unknown_check['status'], 'labels unrecognized table as unknown' );

$blocked_drop = $scanner->drop_tables( array( 'wp_yoast_indexable' ), false );
speedex_assert( empty( $blocked_drop['dropped'] ) && array( 'wp_yoast_indexable' ) === $blocked_drop['skipped'], 'refuses dropping tables without backup confirmation' );

// --- Tools DatabaseBackup tests ---
$backup = new \Speedex\Tools\DatabaseBackup( null );
$header = $backup->build_header( 'test_db' );
speedex_assert( false !== strpos( $header, 'SET NAMES utf8mb4;' ), 'backup header sets utf8mb4' );
speedex_assert( 'NULL' === $backup->escape_sql_value( null ), 'escapes null as NULL' );
speedex_assert( "'it\\'s;ok'" === $backup->escape_sql_value( "it's;ok" ), 'escapes single quotes safely' );

$sql_sample = "-- comment\nINSERT INTO `wp_options` VALUES ('a;b', 'c\\'d');\n/* block; */ UPDATE `wp_options` SET v = \"x;y\";\n";
$stmts = $backup->split_sql_statements( $sql_sample );
speedex_assert( 2 === count( $stmts ), 'split_sql_statements ignores semicolons in quotes and comments' );

$blocked_restore = $backup->restore_sql( $sql_sample, false );
speedex_assert( 0 === $blocked_restore['executed'], 'refuses SQL restore without explicit confirmation' );

// --- Tools Tweaks tests ---
$tweaks = new \Speedex\Tools\Tweaks( new \Speedex\Settings() );
$filtered_pings = $tweaks->strip_self_pings(
	array( 'https://example.com/post-1/', 'https://external.org/ref/' ),
	'https://example.com'
);
speedex_assert( array( 'https://external.org/ref/' ) === $filtered_pings, 'strip_self_pings removes internal links only' );

$hb_reduce = $tweaks->resolve_heartbeat_policy( 'reduce' );
speedex_assert( 'reduce' === $hb_reduce['action'] && 60 === $hb_reduce['interval'], 'heartbeat reduce sets 60s interval' );
$hb_disable = $tweaks->resolve_heartbeat_policy( 'disable' );
speedex_assert( 'disable' === $hb_disable['action'] && 0 === $hb_disable['interval'], 'heartbeat disable returns disable action' );
$hb_default = $tweaks->resolve_heartbeat_policy( 'unknown' );
speedex_assert( 'default' === $hb_default['action'] && 15 === $hb_default['interval'], 'heartbeat unknown falls back to default' );

// --- Tools ObjectCacheStatus tests ---
$oc_status = new \Speedex\Tools\ObjectCacheStatus( $detector );
$oc_active = $oc_status->get_report(
	array(
		'redis_ext'     => true,
		'memcached_ext' => false,
		'apcu_ext'      => true,
		'dropin_active' => true,
	)
);
speedex_assert( true === $oc_active['dropin_active'] && 'redis' === $oc_active['recommended'], 'recommends redis when active' );
speedex_assert( array( 'redis', 'apcu' ) === $oc_active['available_backends'], 'lists available object cache backends' );

$oc_none = $oc_status->get_report(
	array(
		'redis_ext'     => false,
		'memcached_ext' => false,
		'apcu_ext'      => false,
		'dropin_active' => false,
	)
);
speedex_assert( 'none' === $oc_none['recommended'] && empty( $oc_none['available_backends'] ), 'reports none when no object cache extension exists' );

// --- Admin AdminPage tests ---
$admin_page = new \Speedex\Admin\AdminPage( new \Speedex\Settings() );
$tabs = $admin_page->get_tabs();
speedex_assert( 8 === count( $tabs ) && array_key_exists( 'database', $tabs ) && array_key_exists( 'media', $tabs ), 'AdminPage defines 8 horizontal main tabs' );
speedex_assert( 0 === $admin_page->calculate_score( array() ), 'score is 0 when all optimizations disabled' );
speedex_assert(
	100 === $admin_page->calculate_score(
		array(
			'page_cache'             => true,
			'browser_cache'          => true,
			'compression'            => true,
			'minify_css'             => true,
			'minify_js'              => true,
			'defer_js'               => true,
			'delay_js'               => true,
			'lazy_load_images'       => true,
			'add_missing_dimensions' => true,
			'font_display_swap'      => true,
			'product_gallery_lcp'    => true,
		)
	),
	'score reaches 100 when core optimizations enabled'
);
speedex_assert( 'Optimized' === $admin_page->get_status_label( 80 ), 'status label Optimized at >=75' );
speedex_assert( 'Needs setup' === $admin_page->get_status_label( 10 ), 'status label Needs setup at <40' );

// --- Admin PresetsAndTransfer tests ---
$transfer = new \Speedex\Admin\PresetsAndTransfer();
$tr_settings = new \Speedex\Settings();
speedex_assert( null === $transfer->apply_preset( 'nonexistent', $tr_settings ), 'rejects invalid preset key' );

$safe = $transfer->apply_preset( 'safe', $tr_settings );
speedex_assert( is_array( $safe ) && true === $safe['page_cache'] && false === $safe['delay_js'], 'safe preset enables caching without delay_js' );

$aggr = $transfer->apply_preset( 'aggressive', $tr_settings );
speedex_assert( is_array( $aggr ) && true === $aggr['delay_js'] && true === $aggr['rucss'], 'aggressive preset enables delay_js and rucss' );

$json = $transfer->export_json( $tr_settings );
speedex_assert( false !== strpos( $json, '"plugin": "speedex"' ), 'export_json includes plugin identifier' );

speedex_assert( null === $transfer->import_json( '{"plugin":"other","settings":{}}', $tr_settings ), 'import_json rejects foreign plugin payload' );
speedex_assert( null === $transfer->import_json( '{bad json', $tr_settings ), 'import_json rejects malformed JSON' );

$imported = $transfer->import_json( '{"plugin":"speedex","settings":{"page_cache":true,"cache_lifespan":9999}}', $tr_settings );
speedex_assert( is_array( $imported ) && true === $imported['page_cache'] && 720 === $imported['cache_lifespan'], 'import_json sanitizes imported values' );

// --- Admin ConflictNotice tests ---
$conflict_notice = new \Speedex\Admin\ConflictNotice();
speedex_assert( array() === $conflict_notice->detect_conflicts( array( 'speedex/speedex.php', 'woocommerce/woocommerce.php' ), false ), 'no conflict when only speedex and woocommerce are active' );

$found_conflicts = $conflict_notice->detect_conflicts( array( 'wp-rocket/wp-rocket.php', 'w3-total-cache/w3-total-cache.php' ), false );
speedex_assert( array( 'WP Rocket', 'W3 Total Cache' ) === $found_conflicts, 'detects known conflicting active caching plugins' );

$dropin_conflict = $conflict_notice->detect_conflicts( array(), true );
speedex_assert( array( 'External advanced-cache.php drop-in' ) === $dropin_conflict, 'detects foreign advanced-cache.php drop-in conflict' );

$sig_a = $conflict_notice->build_signature( array( 'WP Rocket', 'W3 Total Cache' ) );
$sig_b = $conflict_notice->build_signature( array( 'W3 Total Cache', 'WP Rocket' ) );
speedex_assert( $sig_a === $sig_b, 'conflict signature is order-independent' );

// --- HtmlPipeline tests ---
$pipe_settings = new \Speedex\Settings();
$pipe_settings->update(
	array(
		'minify_html'        => true,
		'lazy_load_images'   => true,
		'lazy_load_exclude_first' => 0,
		'preconnect_domains' => array( 'https://fonts.gstatic.com' ),
		'font_display_swap'  => true,
		'defer_js'           => true,
	)
);
$pipeline = new \Speedex\Optimize\HtmlPipeline( $pipe_settings );
$sample_html = '<!doctype html><html><head><title>T</title><style>@font-face{font-family:X;src:url(a.woff2);}</style></head><body><img src="/a.jpg" width="10" height="10"><script src="/app.js"></script></body></html>';
$out_html = $pipeline->process( $sample_html );
speedex_assert( false !== strpos( $out_html, 'rel="preconnect"' ), 'HtmlPipeline injects preconnect hint' );
speedex_assert( false !== strpos( $out_html, 'font-display:swap' ) || false !== strpos( $out_html, 'font-display: swap' ), 'HtmlPipeline adds font-display swap' );
speedex_assert( false !== strpos( $out_html, 'data-speedex-src="/a.jpg"' ), 'HtmlPipeline applies lazy load to images' );
speedex_assert( false !== strpos( $out_html, 'defer' ), 'HtmlPipeline applies defer to scripts' );

// --- SiteAnalyzer tests ---
$analyzer = new \Speedex\Admin\SiteAnalyzer();
$adv_html = '<html><head><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter"><link rel="stylesheet" href="/1.css"><link rel="stylesheet" href="/2.css"><link rel="stylesheet" href="/3.css"><link rel="stylesheet" href="/4.css"></head><body><img src="/hero.webp"><img src="/card.webp" width="100" height="100"><script src="/jquery.min.js"></script><iframe src="https://www.youtube.com/embed/abc"></iframe></body></html>';
$adv_res = $analyzer->analyze_live_html( $adv_html, 'https://example.com/' );
speedex_assert( ! empty( $adv_res['recommendations']['lazy_load_exclude'] ) && in_array( 'hero.webp', $adv_res['recommendations']['lazy_load_exclude'], true ), 'SiteAnalyzer adds above-the-fold image to lazy_load_exclude' );
speedex_assert( ! empty( $adv_res['recommendations']['preconnect_domains'] ), 'SiteAnalyzer discovers external origins for preconnect' );
speedex_assert( ! empty( $adv_res['recommendations']['rucss'] ) && 'async' === $adv_res['recommendations']['rucss_behavior'], 'SiteAnalyzer recommends RUCSS in safe async mode when 5+ stylesheets found' );
speedex_assert( ! empty( $adv_res['recommendations']['youtube_facade'] ), 'SiteAnalyzer recommends YouTube facade when embed found' );
speedex_assert( ! empty( $adv_res['recommendations']['defer_js_exclude'] ) && in_array( 'jquery.min.js', $adv_res['recommendations']['defer_js_exclude'], true ), 'SiteAnalyzer protects jquery.min.js in defer_js_exclude' );

// --- ScriptOptimizer non-JS script guard tests ---
$script_opt = new \Speedex\Optimize\ScriptOptimizer();
$spec_tag   = '<script type="speculationrules">{"prefetch":[{"source":"document"}]}</script>';
speedex_assert( $script_opt->apply_delay( $spec_tag ) === $spec_tag, 'ScriptOptimizer skips type=speculationrules' );
$imp_tag = '<script type="importmap">{"imports":{"a":"./a.js"}}</script>';
speedex_assert( $script_opt->apply_delay( $imp_tag ) === $imp_tag, 'ScriptOptimizer skips type=importmap' );

// --- HtmlPipeline CLS & JS dependency safety tests ---
$pipe_settings = new \Speedex\Settings(
	array(
		'rucss'          => true,
		'rucss_behavior' => 'async',
		'defer_js'       => true,
	)
);
$pipe_sample = '<html><head><link rel="stylesheet" href="https://example.com/wp-content/uploads/elementor/css/post-12.css"><link rel="stylesheet" href="https://example.com/wp-content/plugins/extra/widgets.css"><script src="https://example.com/wp-includes/js/jquery/jquery.min.js"></script><script id="jquery-ui-core-js-before">jQuery(function(){});</script><script src="https://example.com/wp-includes/js/dist/i18n.min.js"></script><script id="wp-i18n-js-after">wp.i18n.setLocaleData({});</script></head><body><h1>Test</h1></body></html>';
$pipe_out    = ( new \Speedex\Optimize\HtmlPipeline( $pipe_settings ) )->process( $pipe_sample );
speedex_assert( false !== strpos( $pipe_out, 'post-12.css' ) && false === strpos( $pipe_out, 'post-12.css" media="print"' ), 'HtmlPipeline keeps Elementor layout CSS blocking in RUCSS async mode' );
speedex_assert( false !== strpos( $pipe_out, 'jquery.min.js"' ) && false === strpos( $pipe_out, 'jquery.min.js" defer' ), 'HtmlPipeline skips defer on jquery.min.js when inline -js-before exists' );
speedex_assert( false !== strpos( $pipe_out, 'i18n.min.js"' ) && false === strpos( $pipe_out, 'i18n.min.js" defer' ), 'HtmlPipeline skips defer on i18n.min.js when wp-i18n-js-after exists' );

$ui_html = '<html><body><script src="/swiper.min.js"></script><script src="/gsap.min.js"></script><script src="/typed.min.js"></script><script src="/advanced-slider.js"></script><script src="/back-to-top.js"></script><script src="/wp-content/themes/custom/my-hero-slider.js?ver=1.0"></script><script id="custom-widget-js-before">window.foo = 1;</script><script id="google_gtagjs-js-after">window.dataLayer=[];</script></body></html>';
$ui_res  = $analyzer->analyze_live_html( $ui_html, 'https://example.com/' );
speedex_assert( in_array( 'swiper', $ui_res['recommendations']['delay_js_exclude'], true ) && in_array( 'my-hero-slider.js', $ui_res['recommendations']['delay_js_exclude'], true ) && in_array( 'custom-widget', $ui_res['recommendations']['defer_js_exclude'], true ) && ! in_array( 'google_gtagjs', $ui_res['recommendations']['delay_js_exclude'], true ), 'SiteAnalyzer detects custom UI slider JS and inline handles while never excluding gtag from delay_js' );

$bad_origin_sanitized = \Speedex\Settings::sanitize( array( 'preconnect_domains' => array( 'Vazirmatn-Regular.woff2', 'http://vazirmatn-bold.woff2', 'https://fonts.gstatic.com' ) ) );
speedex_assert( array( 'https://fonts.gstatic.com' ) === $bad_origin_sanitized['preconnect_domains'], 'Settings rejects bare font filenames coerced into http:// origins' );

$css_ui_res = $analyzer->analyze_live_html( '<html><head><link rel="stylesheet" href="https://example.com/wp-content/plugins/elementskit/assets/css/stylish-list.css?ver=1.0"></head><body></body></html>', 'https://example.com/' );
speedex_assert( ! empty( $css_ui_res['recommendations']['rucss_exclude'] ) && in_array( 'stylish-list.css', $css_ui_res['recommendations']['rucss_exclude'], true ), 'SiteAnalyzer detects UI widget CSS for rucss_exclude' );

// --- Preload XML sitemap parser tests ---
$preload_obj = new \Speedex\PageCache\Preload();
$sitemap_xml = '<sitemapindex><sitemap><loc>https://example.com/post-sitemap.xml</loc></sitemap><sitemap><loc>https://evil.example/other.xml</loc></sitemap></sitemapindex><urlset><url><loc>https://example.com/about/</loc></url><url><loc>https://example.com/?s=foo</loc></url><url><loc>https://evil.example/page/</loc></url></urlset>';
$sm_parsed   = $preload_obj->parse_sitemap_xml( $sitemap_xml, 'example.com' );
speedex_assert( array( 'https://example.com/post-sitemap.xml' ) === $sm_parsed['sitemaps'], 'Preload parses same-host child sitemaps only' );
speedex_assert( array( 'https://example.com/about/' ) === $sm_parsed['urls'], 'Preload skips query strings and foreign hosts in sitemaps' );

// --- FontsAndHints external font-display & unused preconnect tests ---
$f_hints = new \Speedex\Optimize\FontsAndHints();
$css_block = '@font-face{font-family:Iconsax;src:url(fonts/outline-iconsax.ttf?gjd976);font-display:block}';
$css_swapped = $f_hints->force_font_display_swap( $css_block );
speedex_assert( false !== strpos( $css_swapped, 'font-display: swap' ) && false === strpos( $css_swapped, 'font-display:block' ), 'force_font_display_swap replaces block with swap' );
$css_abs = $f_hints->absolutize_css_urls( $css_swapped, 'https://example.com/wp-content/plugins/icons/' );
speedex_assert( false !== strpos( $css_abs, 'https://example.com/wp-content/plugins/icons/fonts/outline-iconsax.ttf?gjd976' ), 'absolutize_css_urls resolves relative font URLs' );

$pre_html = '<head><link rel="preconnect" href="https://www.googletagmanager.com" crossorigin><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin></head>';
$pre_clean = $f_hints->remove_unused_preconnect_hints( $pre_html, true );
speedex_assert( false === strpos( $pre_clean, 'googletagmanager.com' ), 'remove_unused_preconnect_hints strips GTM when delay_js is active' );
speedex_assert( false !== strpos( $pre_clean, 'fonts.gstatic.com' ), 'remove_unused_preconnect_hints keeps non-delayed origins' );
$filtered_origins = $f_hints->filter_preconnect_origins( array( 'https://www.googletagmanager.com', 'https://cdn.example.com' ), true );
speedex_assert( $filtered_origins === array( 'https://cdn.example.com' ), 'filter_preconnect_origins drops delayed third-party hosts' );

$new_defaults = \Speedex\Settings::defaults();
speedex_assert( array_key_exists( 'font_display_swap_external', $new_defaults ) && false === $new_defaults['font_display_swap_external'], 'font_display_swap_external defaults to false' );
speedex_assert( array_key_exists( 'remove_unused_preconnect', $new_defaults ) && false === $new_defaults['remove_unused_preconnect'], 'remove_unused_preconnect defaults to false' );

// --- OrphanTablesScanner safety against active/inactive plugin tables ---
$o_scanner = new \Speedex\Tools\OrphanTablesScanner( null );
$installed = array( 'easy-mcp-ai', 'elementor', 'elementor-pro-updater', 'litespeed-cache', 'seo-by-rank-math' );
speedex_assert( 'installed_plugin' === $o_scanner->classify_table( 'dydbsec_actionscheduler_actions', 'dydbsec_', $installed )['status'], 'Action Scheduler table is protected' );
speedex_assert( 'installed_plugin' === $o_scanner->classify_table( 'dydbsec_easy_mcp_ai_tokens', 'dydbsec_', $installed )['status'], 'easy-mcp-ai table is protected via slug prefix' );
speedex_assert( 'installed_plugin' === $o_scanner->classify_table( 'dydbsec_e_notes', 'dydbsec_', $installed )['status'], 'Elementor Pro e_notes table is protected even with -updater folder' );
speedex_assert( 'installed_plugin' === $o_scanner->classify_table( 'dydbsec_litespeed_avatar', 'dydbsec_', $installed )['status'], 'Inactive litespeed-cache avatar table is protected' );
speedex_assert( 'unknown' === $o_scanner->classify_table( 'dydbsec_dy_call_clicks', 'dydbsec_', $installed )['status'], 'Custom unknown table is not marked known_deleted' );

// --- Installer WP_CACHE wp-config.php tests ---
$cfg_installer = new \Speedex\PageCache\Installer();
$cfg_plain     = "<?php\n\$table_prefix = 'wp_';\n";
$cfg_added     = $cfg_installer->inject_wp_cache_content( $cfg_plain );
speedex_assert( is_string( $cfg_added ) && false !== strpos( $cfg_added, "define( 'WP_CACHE', true ); /* Added by Speedex */" ), 'inject_wp_cache_content inserts marked WP_CACHE after <?php' );
$cfg_already   = $cfg_installer->inject_wp_cache_content( "<?php\ndefine( 'WP_CACHE', true );\n" );
speedex_assert( null === $cfg_already, 'inject_wp_cache_content leaves existing WP_CACHE true untouched' );
$cfg_flipped   = $cfg_installer->inject_wp_cache_content( "<?php\ndefine( 'WP_CACHE', false );\n" );
speedex_assert( is_string( $cfg_flipped ) && false !== strpos( $cfg_flipped, "define( 'WP_CACHE', true ); /* Added by Speedex */" ) && false === strpos( $cfg_flipped, 'false' ), 'inject_wp_cache_content flips WP_CACHE false to true' );
$cfg_removed   = $cfg_installer->remove_wp_cache_content( $cfg_added );
speedex_assert( is_string( $cfg_removed ) && false === strpos( $cfg_removed, 'WP_CACHE' ), 'remove_wp_cache_content removes Speedex-marked line cleanly' );
$cfg_foreign   = $cfg_installer->remove_wp_cache_content( "<?php\ndefine( 'WP_CACHE', true );\n" );
speedex_assert( null === $cfg_foreign, 'remove_wp_cache_content never touches user-managed WP_CACHE' );
$cfg_orphan    = $cfg_installer->inject_wp_cache_content( "<?php\n /* Added by Speedex */\n// firewall\n" );
speedex_assert( is_string( $cfg_orphan ) && 1 === substr_count( $cfg_orphan, '/* Added by Speedex */' ) && false !== strpos( $cfg_orphan, "define( 'WP_CACHE', true ); /* Added by Speedex */" ), 'inject_wp_cache_content repairs orphaned Speedex marker comment' );

$dropin_src = $cfg_installer->build_dropin( '/tmp/speedex-cache', 3600 );
speedex_assert( false !== strpos( $dropin_src, 'zlib.output_compression' ), 'drop-in guards against zlib double-gzip' );
speedex_assert( false !== strpos( $dropin_src, 'ob_gzhandler' ), 'drop-in guards against ob_gzhandler double-gzip' );
speedex_assert( false !== strpos( $dropin_src, 'Content-Length: ' ), 'drop-in sends Content-Length header with gzip payload' );
speedex_assert( false !== strpos( $dropin_src, "Content-Encoding: br" ) && false !== strpos( $dropin_src, "'.br'" ), 'drop-in supports pre-compressed Brotli (.br) before gzip' );
speedex_assert( false !== strpos( $dropin_src, 'HTTP_X_SPEEDEX_PRELOAD' ) && false !== strpos( $dropin_src, "'STALE'" ), 'drop-in supports Stale-While-Revalidate and preload bypass' );
speedex_assert( false !== strpos( $dropin_src, "'' !== \$speedex_page_token" ), 'drop-in hands expired paginated pages to PageCacheManager for on-demand SWR refresh' );

// --- Direct cache directory access protection tests ---
$ht_block = ( new \Speedex\Server\HtaccessManager() )->build_block( array( 'page_cache' => true ) );
speedex_assert( false !== strpos( $ht_block, 'THE_REQUEST' ) && false !== strpos( $ht_block, '(pages|hints)/' ), 'HtaccessManager blocks direct HTTP access to pages/ and hints/ while keeping internal rewrites and fonts/ public' );
$ng_conf = ( new \Speedex\Server\NginxConfig() )->generate( array( 'page_cache' => true ) );
speedex_assert( false !== strpos( $ng_conf, 'wp-content/cache/speedex/(pages|hints)/' ) && false !== strpos( $ng_conf, 'internal;' ), 'NginxConfig marks pages/ and hints/ as internal only' );

// --- Pagination query caching tests ---
$pg_rules = new \Speedex\PageCache\Rules();
speedex_assert( true === $pg_rules->is_cacheable_request( array( 'method' => 'GET', 'uri' => '/plugins/?pg=2', 'query' => array( 'pg' => '2' ) ) ), 'Rules allows numeric pagination query ?pg=2' );
speedex_assert( false === $pg_rules->is_cacheable_request( array( 'method' => 'GET', 'uri' => '/plugins/?pg=abc', 'query' => array( 'pg' => 'abc' ) ) ), 'Rules rejects non-numeric pagination query ?pg=abc' );
speedex_assert( false === $pg_rules->is_cacheable_request( array( 'method' => 'GET', 'uri' => '/plugins/?pg=2&foo=bar', 'query' => array( 'pg' => '2', 'foo' => 'bar' ) ) ), 'Rules rejects mixed arbitrary query args' );
$pg_file = new \Speedex\PageCache\PageFile();
speedex_assert( '/tmp/cache/pages/https/example.com/plugins/__q-pg-2/index.html' === $pg_file->path_for_request( '/tmp/cache', 'example.com', '/plugins/?pg=2', false, true ), 'PageFile isolates ?pg=2 into __q-pg-2 subdir' );

// --- Unified ArtifactCache tests ---
$artifacts = new \Speedex\Optimize\ArtifactCache();
speedex_assert( '/tmp/speedex/hints/' . md5( '/about/' ) . '.json' === $artifacts->resolve_path( '/tmp/speedex', 'hints', '/about/', 'json' ), 'ArtifactCache resolves hints path inside speedex root' );
speedex_assert( '/tmp/speedex/rucss/' . md5( '/|async' ) . '.css' === $artifacts->resolve_path( '/tmp/speedex', 'rucss', '/|async', 'css' ), 'ArtifactCache resolves rucss path inside speedex root' );
speedex_assert( '/tmp/speedex/min/' . md5( '/|assets' ) . '.css' === $artifacts->resolve_path( '/tmp/speedex', 'min', '/|assets', 'css' ), 'ArtifactCache resolves min path inside speedex root' );
speedex_assert( '' === $artifacts->resolve_path( '/tmp/speedex', 'evil', '/a/', 'php' ), 'ArtifactCache rejects unknown buckets' );
speedex_assert( '' === $artifacts->resolve_path( '/tmp/speedex', 'hints', '/a/', 'php!' ), 'ArtifactCache rejects invalid extensions' );

// --- Purge wildcard prefix tests ---
$purge_obj = new \Speedex\PageCache\Purge();
speedex_assert( '/tmp/cache/pages/https/example.com/blog' === $purge_obj->resolve_prefix_dir( '/tmp/cache', 'example.com', '/blog/', true ), 'Purge resolves HTTPS wildcard prefix directory' );
speedex_assert( '/tmp/cache/pages/http/example.com' === $purge_obj->resolve_prefix_dir( '/tmp/cache', 'example.com', '/', false ), 'Purge resolves root HTTP wildcard prefix directory' );
speedex_assert( '' === $purge_obj->resolve_prefix_dir( '/tmp/cache', 'example.com', '/blog/../etc', true ), 'Purge rejects traversal in wildcard prefix' );
speedex_assert( '' === $purge_obj->resolve_prefix_dir( '/tmp/cache', 'bad/host', '/blog/', true ), 'Purge rejects invalid host in wildcard prefix' );

// --- New module checks: preload_fonts & delay_selected ---
$pf_defaults = \Speedex\Settings::defaults();
speedex_assert( array_key_exists( 'preload_fonts', $pf_defaults ) && is_array( $pf_defaults['preload_fonts'] ), 'preload_fonts setting exists in schema' );
$pf_tags = ( new \Speedex\Optimize\FontsAndHints() )->build_resource_hints( array(), array(), array( 'https://example.com/fonts/main.woff2' ) );
speedex_assert( 1 === count( $pf_tags ) && false !== strpos( $pf_tags[0], 'as="font"' ) && false !== strpos( $pf_tags[0], 'font/woff2' ), 'build_resource_hints emits WOFF2 font preload tag' );
$sel_opt = new \Speedex\Optimize\ScriptOptimizer();
speedex_assert( true === $sel_opt->matches_selected_tag( '<script src="https://www.googletagmanager.com/gtag/js"></script>', array( 'googletagmanager' ) ), 'matches_selected_tag matches selected script' );
speedex_assert( false === $sel_opt->matches_selected_tag( '<script src="/theme/main.js"></script>', array( 'googletagmanager' ) ), 'matches_selected_tag ignores non-selected script' );

$snippet_code = strtolower( "\$table = \$wpdb->prefix . 'dy_call_clicks';" );
speedex_assert( true === $o_scanner->is_table_referenced_in_snippets( 'dydbsec_dy_call_clicks', 'dydbsec_', $snippet_code ), 'Table referenced in snippet is protected' );
speedex_assert( false === $o_scanner->is_table_referenced_in_snippets( 'dydbsec_old_unused_tbl', 'dydbsec_', $snippet_code ), 'Unreferenced table after snippet deletion is not protected' );

echo "UNIT TESTS: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
