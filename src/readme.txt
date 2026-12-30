=== Speedex – Cache, Speed & Core Web Vitals ===
Contributors: wpgit
Tags: cache, page cache, performance, speed, core web vitals
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fast, free cache and speed plugin for LiteSpeed, Apache & Nginx. Boost Core Web Vitals, WebP/AVIF, lazy load, and database cleanup.

== Description ==

Speedex is a fast, lightweight, and completely free WordPress caching and performance optimization plugin built to improve your real-world loading speed and Core Web Vitals (LCP, INP, TBT, CLS, FCP, and TTFB) — without paid locks, tracking, or complicated setup.

Whether your site runs on LiteSpeed, OpenLiteSpeed, Apache, or Nginx, Speedex automatically detects your server and delivers cached pages instantly with native headers and clean, reversible rules. Everything is controlled from a clean, accessible, RTL/LTR-ready dashboard with smart one-click site analysis.

Key design principles:

* 100% free and GPLv2 or later licensed — no paywalls, no artificial limits, no obfuscated code.
* Zero tracking, zero forced branding, and zero mandatory external SaaS services.
* Built to pass WordPress.org Plugin Check (PCP) and WordPress Coding Standards.
* English primary language, 100% translation-ready with full Persian (`fa_IR`) localization support.

== Installation ==

1. Upload the `speedex` folder to the `/wp-content/plugins/` directory, or install the plugin ZIP through the WordPress **Plugins > Add New** screen.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Configure caching and optimization settings from the Speedex admin panel.

== Frequently Asked Questions ==

= Is Speedex completely free? =

Yes. Speedex is 100% free and open-source under GPLv2 or later with no paid locks or trial limitations.

= Which web servers are supported? =

Speedex detects your server automatically and is designed for LiteSpeed, Apache, and Nginx environments.

= Does Speedex collect or send any user data? =

No. Speedex does not include telemetry, tracking, or hidden external requests.

== Changelog ==

= 1.0.0 =
* First stable public release of Speedex (100% free, GPLv2 or later, 0 errors / 0 warnings on WordPress.org Plugin Check).
* Full multi-server page caching for LiteSpeed / OpenLiteSpeed, Apache, Nginx, and PHP fallback with automatic `WP_CACHE` (`/* Added by Speedex */`) and `advanced-cache.php` drop-in management.
* Complete Core Web Vitals optimization pipeline (`HtmlPipeline`): HTML/CSS/JS minification & combination, RUCSS, JS defer & delay until interaction, inline & local-stylesheet `font-display: swap`, automatic removal of unused `preconnect` hints when Delay JS is active, LCP preload hints with `fetchpriority="high"`, CLS dimensions, Lazy Load & YouTube Facade, and Pull-Zone CDN rewriting.
* Built-in `WebP` / `AVIF` converter (WordPress Image Editor API) with auto-on-upload, batch conversion, and safe removal of Speedex-created files only.
* Safe database optimizer: cleanup cards & schedule, single/bulk `MyISAM` to `InnoDB` conversion (backup-confirmed), protected orphan table scanner (protects core, `actionscheduler_*`, and all active/inactive installed plugins), and phpMyAdmin-compatible `.sql` backup export.
* Modern responsive RTL/LTR emerald admin panel with sticky horizontal tabs, sticky side stats card (live SVG gauge, Preload/Purge/Save actions), exact deep-linking (`#tab=&subtab=&field=`), Quick & Advanced Site Analyzer, selective purge, JSON import/export, migration helpers, one-click presets, troubleshooting tools (`?nospeedex=1`, `SPEEDEX_DISABLE`, Reset All Settings), and official vector SVG logo (`assets/images/speedex-icon.svg`).
* Persistent `Preload` queue crawling all public post types and taxonomies, automatic lifecycle cache purge hooks, conflicting caching plugin detection, WP-CLI commands, and 100% translation-ready English (`en_US`) source strings with complete Persian (`fa_IR`) localization.

= 0.7.6 =
* Added automatic conflicting caching plugin and foreign `advanced-cache.php` drop-in detection with a dismissible admin warning notice (`ConflictNotice`).

= 0.7.5 =
* Suppressed the final two expected `SchemaChange` Plugin Check notices in `DatabaseBackup` (read-only `SHOW CREATE TABLE` export) and `DatabaseOptimizer` (explicit admin opt-in `InnoDB` conversion after backup confirmation) — achieving 0 errors and 0 warnings.

= 0.7.4 =
* Resolved all official WordPress Plugin Check (PCP) errors and warnings across Installer, DatabaseBackup, DatabaseOptimizer, OrphanTablesScanner, UsedCss, ImageConverter, Plugin, and readme.txt (`Tested up to: 7.2`).

= 0.7.3 =
* Final pre-release verification across all phases: re-ran i18n compilation, structural/security validation, full PCP/WPCS audit (0 errors, 0 warnings), and local archive verification.

= 0.7.2 =
* Completed publication-ready end-user documentation (installation, LiteSpeed/Apache/Nginx guides, all 8 tabs and sub-tabs, actions, WP-CLI commands, and full troubleshooting/recovery guide) and updated Persian `README.md`.

= 0.7.1 =
* Completed full Plugin Check (PCP) and WPCS audit across all 47 PHP, 3 JS, and 1 CSS files (0 errors, 0 warnings); removed remaining `parse_url()` fallback in `Optimize\FontsAndHints` in favor of `wp_parse_url()`.

= 0.6.4 =
* Phase 6 final verification: re-ran all structural, security, i18n (161 Persian strings), and archive checks for Admin UI, AdminBar, Presets, and JSON transfer.

= 0.6.3 =
* Wired one-click optimization presets (`Safe`, `Balanced`, `Aggressive`) and JSON settings export inside the `Tools` tab with nonce/capability protection, accessible labels, and 100% Persian (`fa_IR`) translations.

= 0.6.2 =
* Added `Admin\PresetsAndTransfer` providing one-click `Safe`, `Balanced`, and `Aggressive` optimization presets and validated JSON settings export/import.

= 0.6.1 =
* Added clean, accessible Admin UI with sticky summary header (optimization score, status, version, Save Settings button), horizontal main tabs with zero-loss client-side switching, vertical sub-tabs for Media and Database, unified AJAX settings save across all tabs, top Admin Bar menu (`Speedex` → Purge Cache / Settings), dashboard menu with matching submenus, `.sql` backup download, and mandatory backup confirmation checkboxes.

= 0.5.5 =
* Phase 5 final verification: re-ran all structural, security, i18n, and archive checks for database cleanup, InnoDB conversion, orphan table scanner, `.sql` backup/restore, tweaks, object cache status, and WP-CLI commands.

= 0.5.4 =
* Added `Tools\ObjectCacheStatus` (Redis, Memcached, APCu, and `object-cache.php` drop-in reporter) and `Cli\SpeedexCommand` (`wp speedex purge`, `preload`, `status`, `db`) with full Persian (`fa_IR`) translations.

= 0.5.3 =
* Added `Tools\Tweaks` for optional WordPress bloat control (emojis, embeds, XML-RPC, Dashicons, front-end jQuery Migrate, WP version/RSD/shortlink, self-pingbacks, WooCommerce assets/cart fragments, and Heartbeat control).

= 0.5.2 =
* Added `Tools\OrphanTablesScanner` (strictly protects WordPress core tables and ALL active/inactive installed plugins, groups deleted-plugin tables separately from unknown tables, requires explicit backup confirmation before dropping).
* Added pure-PHP `Tools\DatabaseBackup` for phpMyAdmin-compatible `.sql` export and safe `.sql` statement splitting/restore with explicit confirmation.

= 0.5.1 =
* Added `Tools\DatabaseOptimizer` for safe database cleanup (revisions with keep limit, auto-drafts, trashed posts/comments, spam comments, expired transients, `OPTIMIZE TABLE`, scheduled runs) and opt-in `MyISAM` to `InnoDB` conversion requiring explicit backup confirmation.

= 0.4.6 =
* Phase 4 final verification: re-ran all structural, security, i18n, and archive checks for lazy load, LCP, CLS, modern image serving, CDN rewriting, and local WebP/AVIF conversion/deletion.

= 0.4.5 =
* Added `Media\ImageConverter` using the built-in WordPress Image Editor API for auto-on-upload and batch bulk conversion of `JPG`/`JPEG`/`PNG` to `WebP`/`AVIF` (preserving originals, enforcing high quality, and skipping larger outputs), plus safe bulk deletion of exclusively Speedex-created files tracked via `_speedex_converted_files`.
* Added `image_convert_auto`, `image_convert_format`, `image_convert_quality`, and `image_convert_skip_larger` keys to `Settings::schema()`.

= 0.4.4 =
* Added `Media\CdnAndModernImages` for AVIF/WebP sibling rewriting (Accept-header aware, prefers AVIF) and optional static asset pull-zone CDN URL rewriting.

= 0.4.3 =
* Added `Media\ClsOptimizer` to inject missing image/iframe dimensions, append safe `aspect-ratio` rules, and resolve dimensions strictly for local files (never remote URLs).

= 0.4.2 =
* Added `Media\LcpOptimizer` for LCP image discovery, `fetchpriority="high"` / eager boosting, responsive image preload hints, and WooCommerce first product gallery optimization.

= 0.4.1 =
* Added `Media\LazyLoad` (smart image/iframe/CSS-background lazy loading with `exclude_first` and YouTube facade) and human-readable zero-dependency `assets/js/lazyload.js` using `IntersectionObserver`.

= 0.3.5 =
* Phase 3 final verification: re-ran all structural, security, i18n, and archive checks for asset optimization, RUCSS, JS delay/defer, and font/resource hints.

= 0.3.4 =
* Added `Optimize\FontsAndHints` for automatic `font-display: swap`, Google Fonts stripping, WOFF2 font preloading, and validated `preconnect`/`dns-prefetch`/`preload` resource hints.

= 0.3.3 =
* Added `Optimize\ScriptOptimizer` (`defer`, `delay` until first interaction, and scoped `Selected Scripts` mode) and human-readable zero-dependency `assets/js/delay.js` loader supporting both delayed scripts and deferred stylesheets.

= 0.3.2 =
* Added `Optimize\UsedCss` (RUCSS) engine for unused CSS pruning with selector `safelist`, nested `@media`/`@supports` support, `@font-face`/`@keyframes` preservation, and `delay` / `async` / `remove` stylesheet delivery modes.

= 0.3.1 =
* Added zero-dependency HTML, CSS, and JS minifiers (`Optimize\Minify`) and smart asset combiner (`Optimize\Combine`) with `@import`/`@charset` hoisting, exclusion filtering, and safe JS semicolon boundaries.

= 0.2.5 =
* Phase 2 final verification: re-ran all structural, security, i18n, forbidden-term, and archive checks for the multi-server caching engine.

= 0.2.4 =
* Added `PageCacheManager` orchestrator with HTML output buffering, automatic purge hooks (`save_post`, `deleted_post`, `switch_theme`, `comment_post`), WooCommerce cart/checkout/account exclusions, and bounded `Preload` batch runner using `wp_remote_get()`.

= 0.2.3 =
* Added modular file-based page cache engine (`Rules`, `PageFile`, `Store`, `Purge`, and safe `advanced-cache.php` drop-in `Installer` with ownership marker verification and automatic cleanup on deactivation).

= 0.2.2 =
* Added atomic Apache `.htaccess` manager (`# BEGIN Speedex` / `# END Speedex`) using `WP_Filesystem` for Gzip/Brotli, browser cache, and static page cache rewrite rules, with automatic cleanup on deactivation.
* Added optimized Nginx configuration generator covering compression, browser cache, static page cache `try_files`, and cache directory hardening.

= 0.2.1 =
* Added native LiteSpeed / OpenLiteSpeed HTTP header manager (`X-LiteSpeed-Cache-Control`, `X-LiteSpeed-Tag`, `X-LiteSpeed-Purge`, `X-LiteSpeed-Vary`) with strict token validation, CR/LF protection, and unit tests.

= 0.1.4 =
* Phase 1 final verification: re-ran all structural, security, i18n, workflow, and archive checks.

= 0.1.3 =
* Added reusable Gettext `.po` to `.mo` compiler (`tests/compile-mo.js`) and local date-partitioned archive packager (`tests/archive.ps1`).

= 0.1.2 =
* Added local validation and standalone unit test suite (`tests/validate.js`, `tests/unit.php`).
* Added GitHub Actions workflows for CI (PHP 7.4–8.4 lint & tests), safe promotion of `src/` contents to `main`, `Speedex.zip` release packaging, and automated WordPress.org SVN deployment.

= 0.1.1 =
* Initial core scaffold: plugin header, PSR-4 autoloader, Plugin bootstrap, Settings schema, ServerDetector, uninstall cleanup, readme.txt, and initial Persian (`fa_IR`) translation files.
