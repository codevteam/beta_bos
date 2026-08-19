# برنامهٔ بررسی امنیت T-521

## کاربرد

این فایل معیار اجرای T-521 را تعریف می‌کند. هدف، بررسی نهایی auth، CORS، CSP، rate limit، session، API key و media bridge است.

## ترتیب اجرا

### ۱. مرزبندی و دارایی‌ها

- مسیرهای platform، store-admin، storefront و customer را فهرست کن.
- منبع tenant را فقط از Host تأیید کن.
- هر body، query و route را برای `tenant_id` بررسی کن.
- پاسخ، log، audit و bundle را برای secret، token، PII و storage key بررسی کن.

### ۲. احراز هویت و نشست

- Sanctum session، CSRF و cookie attributes را بررسی کن.
- API key را فقط در مسیر مجاز store-admin بررسی کن.
- customer را از مسیر مدیریت جدا نگه دار.
- logout، rotation، expiry و cross-tenant session را آزمون کن.

### ۳. شبکه و مرورگر

- CORS را برای originهای مجاز و origin ناشناس آزمون کن.
- CSP، HSTS، frame، content type و referrer policy را بررسی کن.
- callback پرداخت را از نظر signature، expiry و replay بررسی کن.
- rate limit login، OTP، recovery و callback را آزمون کن.

### ۴. media bridge

- امضا، timestamp، tenant scope و storage boundary را بررسی کن.
- URL یا path دلخواه client نباید به backend یا bridge برسد.
- tenant دیگر باید 404 بگیرد.
- secret bridge نباید در browser، log یا response باشد.

### ۵. supply chain و release

- actionهای CI را pin بررسی کن.
- dependency lockfile و package scriptها را بررسی کن.
- bundle چهار app را scan کن.
- artifact validator و rollback را اجرا کن.

## معیار پذیرش

- [ ] focused security tests برای auth، CORS، CSP، rate limit، session، API key و media bridge سبز است.
- [ ] cross-tenant و unauthenticated access رد می‌شود.
- [ ] secret، token، PII و storage path خام در response، log و bundle نیست.
- [ ] failure با error contract و request ID امن برمی‌گردد.
- [ ] dependency و workflow review proof دارد.
- [ ] full backend suite، Pint و چهار build سبز است.
- [ ] هر finding با severity، reproduction، مالک و remediation ثبت شده است.

## یافته‌ها و تصمیم‌ها (۲۰۲۶-۰۸-۱۹)

### یافته‌های fixed

| # | Severity | یافته | fix |
|---|----------|-------|-----|
| F1 | Medium | `X-Tenant-Host` header override در همه محیط‌ها فعال بود | gate to `local`/`testing` در `ResolveTenantFromHost.php` |
| F2 | Medium | CSP به‌صورت `Report-Only` تنظیم شده بود | تغییر به `Content-Security-Policy` اجباری |
| F3 | Medium | CSP `connect-src` شامل originهای hardcoded development بود | environment-aware: فقط local/testing |
| F4 | Medium | Rate limiter برای store auth، storefront auth، registration، recovery، checkout وجود نداشت | شش limiter جدید + throttle middleware روی مسیرها |

### یافته‌های accepted risk

| # | Severity | یافته | دلیل |
|---|----------|-------|------|
| R1 | Low | `script-src` شامل `unsafe-inline` و `unsafe-eval` | لازم برای Vue/Vite SPA؛ nonce-based CSP قابل اضافه شدن |
| R2 | Low | Sanctum token expiration برای platform admin unlimited | store/customer از session با ۱۲۰ دقیقه expiry استفاده می‌کنند |

### خروجی اجباری

- گزارش یافته‌ها با severity: 0 Critical، 0 High، 4 Medium (fixed)، 2 Low (accepted).
- checklist انتشار به‌روز.
- commit مستقل و push موفق.

## خروجی نهایی

- focused `SecurityAcceptanceTest`: ۴۱ تست و ۹۱ assertion سبز.
- suite کامل backend: ۴۵۲ تست و ۲۱۶۳ assertion.
- Pint: 272 فایل بدون خطا.
- build چهار app: platform-admin، site، store-admin، storefront.
- secret scan: 828 tracked files.
- `git diff --check`: بدون خطا.

## مرزهای بیرونی

T-521 بدون سرور واقعی قابل اجرای repository-owned است. تأیید TLS، DNS، secret store و production target در T-522 و T-523 انجام می‌شود.

## manual checklist برای owner

- [ ] TLS certificate and HSTS verification on production domain.
- [ ] DNS configuration for all subdomains (api, admin, store-admin, storefront, media bridge).
- [ ] Reverse proxy strips `X-Tenant-Host` header in production.
- [ ] CSP nonce-based or hash-based script loading for production (remove `unsafe-inline`/`unsafe-eval`).
- [ ] Sanctum token expiration configured for platform admin tokens.
- [ ] Rate limiter backend (Redis/DB) configured for production.
- [ ] Session encryption (`SESSION_ENCRYPT=true`) enabled in production.
- [ ] CORS `allowed_origins` updated for production domains.
- [ ] Storage bridge HTTPS certificate validity confirmed.
- [ ] Backup and restore drill on production target (T-523).
