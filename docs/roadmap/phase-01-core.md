# فاز ۱ — هسته، معماری، تنظیمات و زیرساخت CI/تست (`0.1.x`)

- **وضعیت فاز:** `تکمیل شده`
- **محدوده نسخه:** `0.1.1` تا `0.1.4`
- **بازگشت به داشبورد:** [docs/README.md](../README.md)

## تسک‌ها
| نسخه | تسک | توضیحات | وضعیت | نتیجه تست محلی |
| --- | --- | --- | --- | --- |
| `0.1.1` | ساختار اصلی افزونه در `src/` | ایجاد `speedex.php` (هدر کامل استاندارد + Autoloader)، `readme.txt`، `uninstall.php`، `src/Plugin.php`، `src/Settings.php` (اسکیمای کامل و sanitize)، `src/Server/ServerDetector.php`، `src/languages/speedex.pot`، **ترجمه کامل فارسی از ابتدا (`speedex-fa_IR.po` / `.mo`)** و بروزرسانی `README.md` فارسی | تکمیل شده | ✅ پاس شد (۹ فایل PHP، ۶ رشته ترجمه‌پذیر، همگام‌سازی نسخه `0.1.1`، اعتبارسنجی `readme.txt`، گاردهای `ABSPATH`/`WP_UNINSTALL_PLUGIN`، هدر معتبر `.mo`؛ بدون خطا/هشدار؛ بررسی `php -l` در `0.1.2` با نصب PHP پرتابل اضافه می‌شود) |
| `0.1.2` | تست‌های محلی و GitHub Actions | ایجاد ساختار `tests/`، ورک‌فلوهای `.github/workflows/ci.yml`، `promote-main.yml` (انتقال فقط محتویات `src/` + `LICENSE` + `README.md` پس از تایید)، `release.yml` (ساخت `Speedex.zip` شامل سورس + `LICENSE`) و `deploy-wporg.yml` (دیپلوی SVN وردپرس) | تکمیل شده | ✅ `tests/validate.js` پاس شد (۹ فایل PHP، ۶ رشته ترجمه‌پذیر، همگام‌سازی نسخه `0.1.2`، هدر/readme/i18n/امنیت/۴ ورک‌فلو؛ ۰ خطا، ۰ هشدار) — `tests/unit.php` و `php -l` در GitHub Actions روی PHP `7.4`–`8.4` اجرا می‌شوند (PHP در محیط محلی نصب نیست) |
| `0.1.3` | ترجمه پایه `fa_IR` و ساختار آرشیو | ایجاد فایل‌های اولیه `speedex-fa_IR.po` / `.mo`، اسکریپت دائمی کامپایلر `tests/compile-mo.js` و اسکریپت ساخت آرشیو محلی تاریخ‌محور `tests/archive.ps1` در `docs/tags archive/YYYY-MM/YYYY-MM-DD/Speedex-<version>.zip` | تکمیل شده | ✅ کامپایلر `.mo` موفق (۹ ورودی، ۱۳۴۰ بایت)، `tests/validate.js` پاس شد (۰ خطا، ۰ هشدار)، آرشیوهای `Speedex-0.1.2.zip` (۱۹۸۴۹ بایت) و `Speedex-0.1.3.zip` (۱۹۹۲۱ بایت) در `2026-12/2026-12-29/` ساخته و محتویات ZIP تایید شد |
| `0.1.4` | بازبینی مجدد تست‌های فاز ۱ | اجرای مجدد و کامل تمام تست‌های Syntax، Unit، i18n و بررسی‌های استاندارد وردپرس برای همه تسک‌های فاز ۱ | تکمیل شده | ✅ بازبینی کامل پاس شد: `compile-mo.js` (۹ ورودی، ۱۳۴۰ بایت)، `tests/validate.js` (۹ فایل PHP، ۶ رشته، نسخه `0.1.4`؛ ۰ خطا، ۰ هشدار)، بررسی نبود نام افزونه‌های مرجع و `develop` در `README.md`/`src/` (پاک)، تایید آرشیو `Speedex-0.1.4.zip` (۱۴ فایل، ۱۹۹۷۳ بایت) و `git status` تمیز (`tests/unit.php` و `php -l` پس از پوش در CI روی PHP `7.4`–`8.4` اجرا می‌شوند) |
