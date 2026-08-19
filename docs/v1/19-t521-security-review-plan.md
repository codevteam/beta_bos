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

### یافته‌های fixed (اولیه + follow-up)

| # | Severity | یافته | fix |
|---|----------|-------|-----|
| F1 | Medium | `X-Tenant-Host` header override در همه محیط‌ها | gate to `local`/`testing` |
| F2 | Medium | CSP `Report-Only` | enforced `Content-Security-Policy` |
| F3 | Medium | CSP `connect-src` hardcoded | env-driven (`CSP_CONNECT_SRC`) |
| F4 | Medium | Rate limiters ناقص | 6 limiters + configurable via env |
| F5 | Medium | `unsafe-eval` بدون proof | removed — verified no eval/new Function |
| F6 | Medium | CORS hardcoded origins | env-driven (`CORS_ALLOWED_ORIGINS`) + fail closed |
| F7 | Medium | Sanctum token unlimited | 1440 min TTL via `SANCTUM_PLATFORM_TOKEN_EXPIRATION` |
| F8 | Low | TrustProxies missing | `Illuminate\Http\Middleware\TrustProxies` added |
| F9 | Low | HSTS includeSubDomains unconditional | conditional via `HSTS_INCLUDE_SUBDOMAINS` |
| F10 | Low | Rate limit keys generic | IP+email/login، IP+host/store-auth، IP+tenant+customer/checkout |

### یافته‌های accepted risk

| # | Severity | یافته | دلیل |
|---|----------|-------|------|
| R1 | Low | `script-src` شامل `unsafe-inline` | لازم برای Vue/Vite inline styles؛ nonce-based CSP قابل اضافه شدن |

### خروجی نهایی

- focused `SecurityAcceptanceTest`: ۵۳ تست و ۱۱۶ assertion سبز.
- suite کامل backend: ۴۶۴ تست و ۲۱۸۸ assertion.
- Pint: 273 فایل.
- build چهار app: platform-admin، site، store-admin، storefront.
- secret scan: 829 tracked files.
- `git diff --check`: بدون خطا.
- Playwright smoke tests: `tests/e2e/security-smoke.spec.ts`.

## مرزهای بیرونی

T-521 بدون سرور واقعی قابل اجرای repository-owned است. تأیید TLS، DNS، secret store و production target در T-522 و T-523 انجام می‌شود.
F-001 (CORS/CSP production config) prerequisite عملیاتی بیرونی است.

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
