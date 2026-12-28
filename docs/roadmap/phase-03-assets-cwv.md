# فاز ۳ — بهینه‌سازی دارایی‌ها و Core Web Vitals (`0.3.x`)

- **وضعیت فاز:** `تکمیل شده`
- **محدوده نسخه:** `0.3.1` تا `0.3.5`
- **بازگشت به داشبورد:** [docs/README.md](../README.md)

## تسک‌ها
| نسخه | تسک | توضیحات | وضعیت | نتیجه تست محلی |
| --- | --- | --- | --- | --- |
| `0.3.1` | فشرده‌سازی و ترکیب CSS/JS/HTML | پیاده‌سازی `Optimize\Minify.php` (مینیفای امن HTML/CSS/JS بدون وابستگی خارجی) و `Optimize\Combine.php` (ترکیب هوشمند با `@charset`/`@import` hoisting، استثناها و جداکننده امن `;` برای JS) + تست‌های واحد | تکمیل شده | ✅ `tests/validate.js` پاس شد (۲۳ فایل PHP، ۶ رشته، نسخه `0.3.1`؛ ۰ خطا، ۰ هشدار)، آرشیو `Speedex-0.3.1.zip` (۲۸ فایل، ۴۳۲۱۱ بایت) ایجاد و تایید شد (`php -l` و `tests/unit.php` پس از تایید پوش روی `develop` در CI اجرا می‌شوند) |
| `0.3.2` | حذف/تعویق CSS استفاده‌نشده (Used CSS / RUCSS) | پیاده‌سازی `Optimize\UsedCss.php` با استخراج توکن‌های DOM، پشتیبانی از بلاک‌های تودرتو `@media`/`@supports`، حفظ `@font-face`/`@keyframes`، `safelist` سلکتورها، استثنای فایل‌ها و ۳ رفتار `delay`، `async` و `remove` + تست‌های واحد | تکمیل شده | ✅ `tests/validate.js` پاس شد (۲۴ فایل PHP، ۶ رشته، نسخه `0.3.2`؛ ۰ خطا، ۰ هشدار)، آرشیو `Speedex-0.3.2.zip` (۲۹ فایل، ۴۶۰۶۸ بایت) ایجاد و تایید شد (`php -l` و `tests/unit.php` پس از تایید پوش روی `develop` در CI اجرا می‌شوند) |
| `0.3.3` | بهینه‌سازی JS (INP / TBT) | پیاده‌سازی `Optimize\ScriptOptimizer.php` (`Defer JS`، `Delay JS until interaction` و `Selected Scripts` با محدوده `home`/`site`) + اسکریپت سبک و خوانای `assets/js/delay.js` (فعال‌سازی همزمان JS و CSSهای `data-speedex-href`) + تست‌های واحد | تکمیل شده | ✅ `tests/validate.js` پاس شد (۲۷ فایل PHP، ۶ رشته، نسخه `0.3.3`؛ ۰ خطا، ۰ هشدار)، آرشیو `Speedex-0.3.3.zip` (۳۳ فایل، ۴۸۸۵۹ بایت) ایجاد و تایید شد (`php -l` و `tests/unit.php` پس از تایید پوش روی `develop` در CI اجرا می‌شوند) |
| `0.3.4` | فونت‌ها و Resource Hints | پیاده‌سازی `Optimize\FontsAndHints.php` (`font-display: swap` خودکار، حذف Google Fonts در صورت فعال‌سازی، `preload` فایل‌های WOFF2 با `crossorigin` و تولید تگ‌های معتبر و بدون تکرار `preconnect`/`dns-prefetch`/`preload`) + تست‌های واحد | تکمیل شده | ✅ `tests/validate.js` پاس شد (۲۸ فایل PHP، ۶ رشته، نسخه `0.3.4`؛ ۰ خطا، ۰ هشدار)، آرشیو `Speedex-0.3.4.zip` (۳۴ فایل، ۵۱۰۸۹ بایت) ایجاد و تایید شد (`php -l` و `tests/unit.php` پس از تایید پوش روی `develop` در CI اجرا می‌شوند) |
| `0.3.5` | بازبینی مجدد تست‌های فاز ۳ | اجرای مجدد و کامل تمام تست‌های بهینه‌سازی CSS/JS/HTML/فونت و Hintها | تکمیل شده | ✅ بازبینی کامل پاس شد: `compile-mo.js` (۹ ورودی، ۱۳۴۰ بایت)، `tests/validate.js` (۲۸ فایل PHP، ۶ رشته، نسخه `0.3.5`؛ ۰ خطا، ۰ هشدار)، تایید آرشیو `Speedex-0.3.5.zip` (۳۴ فایل، ۵۱۱۲۴ بایت) و `git status` تمیز (`php -l` و `tests/unit.php` پس از تایید پوش روی `develop` در CI اجرا می‌شوند) |
