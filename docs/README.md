# داشبورد وضعیت پروژه Speedex

**Speedex** یک افزونه کش و بهینه‌سازی سرعت کاملاً **رایگان**، متن‌باز (`GPLv2 or later`) و مطابق استانداردهای رسمی مخزن وردپرس (`wordpress.org/plugins`) است که با پشتیبانی کامل از **LiteSpeed**، **Apache** و **Nginx** و پوشش کامل معیارهای **PageSpeed Insights / Core Web Vitals** طراحی می‌شود.

## وضعیت لحظه‌ای پروژه
- **نسخه فعلی:** **`1.0.0`** (اولین نسخه پایدار آماده انتشار عمومی؛ تایید ۰ خطا و ۰ هشدار در Plugin Check رسمی وردپرس)
- **نسخه هدف انتشار اولیه:** `1.0.0` (تکمیل و منتقل‌شده به شاخه `main`)
- **فاز فعلی:** فاز ۷ — **`تکمیل شده`**
- **وضعیت تست زنده:** `96` موبایل / `99` دسکتاپ در PageSpeed Insights (`Accessibility: 100`، `Best Practices: 100`، `SEO: 100`، `CLS: 0.002`، `TBT: 0ms` دسکتاپ)، `0` خطای Console و `0` خطای Network.

## نقشه راه فازها (`docs/roadmap/`)
| فاز | عنوان | محدوده نسخه | وضعیت |
| --- | --- | --- | --- |
| [فاز ۱](roadmap/phase-01-core.md) | هسته، معماری، تنظیمات و زیرساخت CI/تست | `0.1.x` | تکمیل شده |
| [فاز ۲](roadmap/phase-02-cache-engine.md) | موتور کش چندوب‌سروری (LiteSpeed / Apache / Nginx) | `0.2.x` | تکمیل شده |
| [فاز ۳](roadmap/phase-03-assets-cwv.md) | بهینه‌سازی دارایی‌ها و Core Web Vitals (INP / TBT / FCP) | `0.3.x` | تکمیل شده |
| [فاز ۴](roadmap/phase-04-media-lcp-cls.md) | بهینه‌سازی رسانه، LCP، CLS و تبدیل/حذف گروهی WebP/AVIF | `0.4.x` | تکمیل شده |
| [فاز ۵](roadmap/phase-05-db-tweaks-cli.md) | دیتابیس، `InnoDB`، اسکنر جداول، بکاپ `.sql`، Tweaks، Object Cache و WP-CLI | `0.5.x` | تکمیل شده |
| [فاز ۶](roadmap/phase-06-ui-i18n.md) | رابط کاربری ساده و کاربرپسند، RTL، دسترسی‌پذیری و ترجمه فارسی | `0.6.x` | تکمیل شده |
| [فاز ۷](roadmap/phase-07-audit-release.md) | ممیزی نهایی PCP، مستندات کاربر و انتشار `1.0.0` | `0.7.x` → `1.0.0` | در حال انجام (`0.7.1`–`0.7.6` تکمیل) |

## مستندات کاربر نهایی (`docs/documents/`)
- [فهرست اصلی مستندات](documents/index.md)
- [نصب و پیکربندی روی وب‌سرورها (`LiteSpeed` / `Apache` / `Nginx`)](documents/installation-and-servers.md)
- [راهنمای کامل تمام ۸ تب و زیرتب‌ها](documents/settings-guide.md)
- [راهنمای اکشن‌ها، ابزارها و `WP-CLI`](documents/actions-and-cli.md)
- [راهنمای جامع عیب‌یابی و خطایابی](documents/troubleshooting.md)

## اصول کلیدی طراحی Speedex
- **رابط کاربری ساده و دسترس‌پذیر:** طراحی شفاف، کاربرپسند و مدرن با تب‌های منظم (`Overview`, `Cache`, `Assets`, `Media`, `Priority`, `Database`, `Tweaks`, `Tools`) و بدون پیچیدگی اضافه — کاملاً متن‌باز و بدون هیچ‌گونه قفل یا ابزار مبهم‌سازی.
- **قدرت چندوب‌سروری:** شناسایی خودکار وب‌سرور و فعال‌سازی بهینه‌ترین روش روی **LiteSpeed**، **Apache** و **Nginx**.
- **پوشش کامل PageSpeed Insights:** تمرکز همزمان روی `LCP`، `INP` / `TBT`، `CLS`، `FCP` و `TTFB`.
- **کاملاً رایگان و منطبق بر قوانین WordPress.org:** صفر ردیابی، صفر تبلیغ اجباری، صفر Paywall، زبان اصلی انگلیسی با پوشش ۱۰۰٪ فارسی (`fa_IR`).
