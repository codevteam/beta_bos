# T-521 — تقسیم کار به Sliceهای کوچک

> وضعیت SQLite: مسیر SQLite در phpunit.xml اکنون یک مسیر legacy بازنشسته‌شده
> (retired) است و دیگر blocker فعال نیست. مسیر رسمی تست backend فقط PostgreSQL
> 16 روی پایگاه‌دادهٔ `beta_bos_test` است (`phpunit.pgsql.xml`). T-524-D هم‌ترازی
> CI و مستندات را انجام داد.

هر slice هدف، فایل، تست و commit مستقل دارد. عامل فقط slice مشخص‌شده را اجرا
کند. بازبینی دوبارهٔ sliceهای DONE ممنوع است، مگر regression قابل تکرار وجود
داشته باشد.

## وضعیت sliceها

| Slice | موضوع | وضعیت |
|---|---|---|
| T-521-A | اجرای واقعی browser و Playwright | DONE (10/10 green) |
| T-521-B | قرارداد request ID و log correlation | DONE در commit 61fcc06 |
| T-521-C | rate-limit identity و 429 | DONE در commit 61fcc06 |
| T-521-D | CSP/CORS و production config | DONE env-driven production fail-closed |
| T-521-E | media tenant isolation و signed URL | DONE در commit 61fcc06 |
| T-521-F | جمع‌بندی نهایی و بستن T-521 | DONE — PostgreSQL suite و Playwright سبز |

## قانون اجرای slice

هر عامل باید فقط این موارد را تحویل دهد:

1. یک هدف محدود.
2. حداکثر چند فایل مرتبط.
3. تست focused همان slice.
4. نتیجهٔ واقعی تست.
5. مستندات همان slice.
6. یک commit و push.

suite کامل فقط در T-521-F اجرا شود، مگر برای تشخیص شکست لازم باشد.

## T-521-F — Final closeout

وضعیت: The PostgreSQL suite is green and is the only official backend test path.
SQLite is a retired legacy path and is not an active blocker.

### Historical SQLite issue

| # | Blocker | Scope | Fix task | Status |
|---|---|---|---|---|
| 1 | PHP 8.4 + SQLite transaction nesting | 460 backend test errors on SQLite | T-524-A تا T-524-D | **retired; not an active blocker** |

**Historical note:** PHP 8.4 changed SQLite transaction handling.
`RefreshDatabase` wraps tests in a transaction; controllers using
مسیر SQLite به‌دلیل ناسازگاری transaction nesting بازنشسته شد. مسیر رسمی تست فقط
PostgreSQL 16 روی `beta_bos_test` است و این موضوع دیگر blocker پروژه نیست.
T-524-A تا T-524-D با انتقال مسیر رسمی تست به PostgreSQL این موضوع را از مسیر
اجرایی خارج کردند. SQLite برای تست backend پشتیبانی نمی‌شود.

### Other verification results (all green)

- ✅ PostgreSQL suite: 548 tests, 2403 assertions, 0 failures, 0 errors
- ✅ Pint: 276 files, 0 violations
- ✅ Frontend builds: 4/4 successful
- ✅ Playwright: 11 passed, 0 failed, 0 skipped (26.0s)
- ✅ Zero T-521 regressions

### باقی‌مانده‌ها و پیش‌نیازها (manual/external)

1. **DNS/TLS واقعی**: دامنه‌های beta-bos.test فقط در محیط توسعه کار می‌کنند.
2. **Secret store**: کلیدهای API و database credentials باید در secret store ذخیره شوند.
3. **Production CORS/CSP values**: مقادیر CORS_ALLOWED_ORIGINS و CSP_CONNECT_SRC باید برای production تنظیم شوند.
4. **Payment provider setup**: درگاه پرداخت باید در sandbox و production پیکربندی شود.
5. **Operational restore drill**: باید در محیط production اجرا شود.
6. **Production logging/alerting**: سیستم نظارت و alerting باید فعال شود.
7. **Backup strategy**: پشتیبان‌گیری PostgreSQL، Redis و media storage باید فعال و تست شود.
8. **SSL/TLS termination**: در production باید فعال باشد.
