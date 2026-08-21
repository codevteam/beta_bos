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

## وضعیت نهایی فعلی

- Playwright browser suite: `11 passed, 0 failed, 0 skipped`.
- T-521-A تا T-521-E proof دارند.
- T-521-F هنوز بسته نشده است؛ full backend suite به‌دلیل اجبار SQLite
  in-memory در `backend/phpunit.xml` با خطاهای transaction nesting مواجه است.
- runtime توسعه و production هدف از PostgreSQL 16 و Redis 7 استفاده می‌کند.
- SQLite دیتابیس runtime نیست. فقط test harness فعلی آن را مجبور می‌کند.
- تصمیم بعدی: Feature/Integration tests به PostgreSQL test database جدا منتقل
  شوند؛ Unit testهای واقعی بدون database اجرا شوند.
- T-522 تا رفع blocker محیط تست و اجرای closeout معتبر شروع نمی‌شود.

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

## Verification follow-up results (۲۰۲۶-۰۸-۲۰)

### ۱. Request ID contract

Every API error response now includes:
- `request_id` in JSON body (non-null).
- `X-Request-Id` response header (same value as body).
- If client sends `X-Request-Id`, it is echoed back. Otherwise a UUID is generated.
- Exception handler generates UUID as fallback when middleware hasn't run.
- Regression test: `request_id_present_on_unhandled_exception_response`, `request_id_matches_between_body_and_header`.

### ۲. Rate limit identity keys

- Platform login: IP + normalized email.
- Store-auth: IP + tenant host + normalized email (was IP + host only).
- Registration/recovery: IP + normalized email.
- Checkout: IP + tenant + customer.
- Tests: `different_accounts_not_blocked_by_same_rate_limit_key`, `store_auth_rate_limit_includes_email_in_key`, `rate_limited_response_returns_429_with_request_id`.

### ۳. CSP/CORS production verification

- CSP `connect-src`: env-driven (`CSP_CONNECT_SRC`), empty = self only, dev origins excluded in production.
- CORS origins: env-driven (`CORS_ALLOWED_ORIGINS`), empty = fail closed.
- Tests: `csp_production_includes_configured_connect_src_origins`, `csp_fail_closed_when_no_config_in_production`, `cors_production_multiple_configured_origins`, `cors_production_preflight_fail_closed`.

### ۴. Media tenant isolation (fixture-backed)

Real tenant A/B fixtures with:
- Public media: tenant B cannot view tenant A's public media (404).
- Signed URLs: tenant B cannot generate signed URL for tenant A's media (404).
- Signed download: tenant B cannot download tenant A's signed media (404).
- Expired signatures: return 403.
- Tampered signatures: return 403.

### ۵. Playwright browser tests

Rewritten as real page-based tests (not just `request` fixture):
- **Page tests**: public site loading, store-admin setup/login, storefront catalog, platform-admin tenants, CSP violation monitoring, console errors, cookies/CSRF, auth redirects, tenant isolation.
- **API request tests**: CSP header, CORS, security headers, error contract, secret leakage.
- CSP violation detection via `securitypolicyviolation` event in browser.

### ۶. Limitations

- **Playwright browser execution blocked**: `@playwright/test` is installed but Chromium binary download fails (network restriction in this environment). Tests are written and ready to execute when Playwright browsers are available. **T-521 status: PARTIAL** until browser execution proof is obtained.
- **GD extension**: Resolved by using `php.exe -c ..\.php\php.ini` which loads `extension=gd`. All 509 tests pass with this flag. PHPUnit must always be invoked with `-c ..\.php\php.ini`.
- CORS preflight: Laravel's built-in `HandleCors` middleware may intercept OPTIONS before custom `CorsMiddleware`. Tests verify no CORS headers for unknown origins.
- CSP verification of production Vite builds requires running Playwright against the built SPA. Source grep confirms no `eval()`/`new Function()` in any app.
