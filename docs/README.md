# داشبورد وضعیت پروژه Speedex

**Speedex** یک افزونه کش و بهینه‌سازی سرعت کاملاً **رایگان**، متن‌باز (`GPLv2 or later`) و مطابق استانداردهای رسمی مخزن وردپرس (`wordpress.org/plugins`) است که با پشتیبانی کامل از **LiteSpeed**، **Apache** و **Nginx** و پوشش کامل معیارهای **PageSpeed Insights / Core Web Vitals** طراحی می‌شود.

## وضعیت لحظه‌ای پروژه
- **نسخه فعلی:** `0.5.5` (فاز ۵ به‌صورت کامل تکمیل شد)
- **نسخه هدف انتشار اولیه:** `1.0.0` (گیت‌هاب `main`، ریلیز `Speedex.zip` و مخزن SVN وردپرس)
- **فاز فعلی:** فاز ۵ — دیتابیس، `InnoDB`، اسکنر جداول، بکاپ `.sql`، Tweaks، Object Cache و WP-CLI (`تکمیل شده`)
- **تسک فعلی:** `0.5.5` — `تکمیل شده`
- **تسک بعدی:** `0.6.1` (فاز ۶) — پنل مدیریت فوق‌ساده و مدرن (`Overview`, `Cache`, `Assets`, `Media`, `Priority`, `Database`, `Tweaks`, `Tools`) + نوار ابزار `AdminBar` + ترجمه ۱۰۰٪ فارسی

## نقشه راه فازها (`docs/roadmap/`)
| فاز | عنوان | محدوده نسخه | وضعیت |
| --- | --- | --- | --- |
| [فاز ۱](roadmap/phase-01-core.md) | هسته، معماری، تنظیمات و زیرساخت CI/تست | `0.1.x` | تکمیل شده |
| [فاز ۲](roadmap/phase-02-cache-engine.md) | موتور کش چندوب‌سروری (LiteSpeed / Apache / Nginx) | `0.2.x` | تکمیل شده |
| [فاز ۳](roadmap/phase-03-assets-cwv.md) | بهینه‌سازی دارایی‌ها و Core Web Vitals (INP / TBT / FCP) | `0.3.x` | تکمیل شده |
| [فاز ۴](roadmap/phase-04-media-lcp-cls.md) | بهینه‌سازی رسانه، LCP، CLS و تبدیل/حذف گروهی WebP/AVIF | `0.4.x` | تکمیل شده |
| [فاز ۵](roadmap/phase-05-db-tweaks-cli.md) | دیتابیس، `InnoDB`، اسکنر جداول، بکاپ `.sql`، Tweaks، Object Cache و WP-CLI | `0.5.x` | تکمیل شده |
| [فاز ۶](roadmap/phase-06-ui-i18n.md) | رابط کاربری ساده و کاربرپسند، RTL، دسترسی‌پذیری و ترجمه فارسی | `0.6.x` | انجام نشده |
| [فاز ۷](roadmap/phase-07-audit-release.md) | ممیزی نهایی PCP، مستندات کاربر و انتشار `1.0.0` | `0.7.x` → `1.0.0` | انجام نشده |

## مستندات کاربر نهایی (`docs/documents/`)
- مستندات کاربر نهایی (راهنمای نصب، پیکربندی روی LiteSpeed / Apache / Nginx، تنظیمات پیشنهادی PageSpeed Insights و پرسش‌های متداول) در فاز ۷ در پوشه [`docs/documents/`](documents/) تکمیل و لینک‌سازی خواهد شد.

## اصول کلیدی طراحی Speedex
- **رابط کاربری ساده و دسترس‌پذیر:** طراحی شفاف، کاربرپسند و مدرن با تب‌های منظم (`Overview`, `Cache`, `Assets`, `Media`, `Priority`, `Database`, `Tweaks`, `Tools`) و بدون پیچیدگی اضافه — کاملاً متن‌باز و بدون هیچ‌گونه قفل یا ابزار مبهم‌سازی.
- **قدرت چندوب‌سروری:** شناسایی خودکار وب‌سرور و فعال‌سازی بهینه‌ترین روش روی **LiteSpeed**، **Apache** و **Nginx**.
- **پوشش کامل PageSpeed Insights:** تمرکز همزمان روی `LCP`، `INP` / `TBT`، `CLS`، `FCP` و `TTFB`.
- **کاملاً رایگان و منطبق بر قوانین WordPress.org:** صفر ردیابی، صفر تبلیغ اجباری، صفر Paywall، زبان اصلی انگلیسی با پوشش ۱۰۰٪ فارسی (`fa_IR`).
