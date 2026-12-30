**English** | [فارسی](README.fa.md)

# Speedex — WordPress Caching & Performance Plugin

**Speedex** is a completely **free**, **open-source** (`GPLv2 or later`) caching and Core Web Vitals optimization plugin for WordPress. It combines a modern, accessible admin experience with native multi-server support for **LiteSpeed / OpenLiteSpeed**, **Apache**, **Nginx**, and **PHP**.

## Key Features

### Multi-Server Page Caching
- **LiteSpeed / OpenLiteSpeed:** Native `X-LiteSpeed-Cache-Control`, `X-LiteSpeed-Tag`, `X-LiteSpeed-Purge`, and `X-LiteSpeed-Vary` headers.
- **Apache:** Atomic, reversible `.htaccess` block (`# BEGIN Speedex` / `# END Speedex`) for Gzip/Brotli compression, long-lived browser caching, and static rules.
- **Nginx:** Ready-to-copy server block configuration with `try_files` and browser caching.
- **Automatic `WP_CACHE` & `advanced-cache.php`:** Managed safely via `WP_Filesystem` with unique markers (`/* Added by Speedex */` and `/* SPEEDEX_ADVANCED_CACHE_DROPIN */`), delivering instant `X-Speedex-Cache: HIT` + `gzip` responses before WordPress loads plugins or the database.
- **Persistent Preload Queue:** Crawls the homepage, all public post types, and all public taxonomies with automatic lifecycle purge hooks and conflicting caching plugin detection.

### Assets & Core Web Vitals Optimization
- Safe **HTML**, **CSS**, and **JavaScript** minification and optional combination with granular exclusion lists.
- **Remove Unused CSS (`RUCSS`)** with `Delay`, `Async`, and `Remove` modes plus `Safelist` selectors.
- **Defer JavaScript** and **Delay JavaScript Until First Interaction** to reduce `INP` and `TBT`.
- **`font-display: swap`** for both inline `@font-face` blocks and local font/icon stylesheets inside `WP_CONTENT_DIR` (cached locally, zero external requests).
- **Remove Unused `preconnect` Hints** automatically for delayed third-party script origins when `Delay JavaScript` is active.
- **LCP & CLS Optimization:** Hero image preload hints with `fetchpriority="high"`, WooCommerce product gallery boost, and local image/iframe dimension injection.

### Media, Modern Images & CDN
- Smart **Lazy Load** for images (with `exclude_first` and custom exclusions), iframes, CSS background images, and a lightweight **YouTube Facade**.
- Built-in **`WebP` / `AVIF` Converter** powered by the **WordPress Image Editor API** (auto-on-upload, batch conversion, original preservation, and safe removal of exclusively Speedex-created files).
- Optional **Pull-Zone CDN URL Rewriting** for static assets.

### Database Tools & Utilities
- Database cleanup cards and schedule (`Daily` / `Weekly` / `Monthly`).
- Single and bulk **`MyISAM` to `InnoDB`** converter requiring explicit backup confirmation.
- Protected **Orphan Table Scanner** (safeguards WordPress core tables, `actionscheduler_*`, and all active/inactive installed plugins; separates confirmed deleted-plugin tables from read-only unrecognized tables).
- phpMyAdmin-compatible **`.sql` Backup Export**.
- **Quick & Advanced Site Analyzer**, selective purge (`URL` / `Tag` / `Post ID` / `Category`), JSON import/export, one-click presets, troubleshooting tools (`?nospeedex=1`, `SPEEDEX_DISABLE`, Reset All Settings), and **`WP-CLI`** commands.

### Admin Experience & Compliance
- Modern, responsive, accessible **RTL/LTR** emerald admin panel with 8 sticky horizontal tabs, 12 vertical sub-tabs, sticky sidebar stats card (live SVG gauge, `Preload`, `Purge`, and `Save`), exact deep-linking, and sub-tab persistence after save.
- **100% Free & WordPress.org Compliant:** `0` errors / `0` warnings on Plugin Check (PCP), zero obfuscation, zero paywalls, zero tracking, and zero forced branding.
- English (`en_US`) primary language with complete Persian (`fa_IR`) localization support.

## Installation

1. Download **`Speedex.zip`** from the [Releases](https://github.com/WpGit-Mirror/Speedex/releases) page.
2. In WordPress Admin, go to **Plugins > Add New > Upload Plugin**.
3. Upload `Speedex.zip`, install, and click **Activate**.
4. Open **Speedex > Dashboard**, run **Check Site**, and click **Apply Recommendations**.

## Requirements

- **WordPress:** `5.8+` (`6.5+` recommended for native `AVIF` support)
- **PHP:** `7.4+` (tested up to `8.4`)
- **Current Version:** `1.0.0`

## License

This project is licensed under the **GPLv2 or later**. See [LICENSE](LICENSE) for full details.
