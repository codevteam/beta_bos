# Security Checklist نهایی

**نسخه:** ۱.۰.۰  
**تاریخ:** ۲۰۲۶-۰۸-۱۳  
**چک‌لیست:** QA Security قبل از پایلوت

## ۱. Authentication & Authorization

- [x] سه مسیر auth جدا: platform admin، store admin، customer.
- [x] `tenant_id` از body/query/route پذیرفته نمی‌شود؛ فقط از Host.
- [x] platform admin با store/customer اشتباه نمی‌شود.
- [x] store admin فقط tenant خود را می‌بیند.
- [x] customer فقط read-only public data یا مسیر customer-auth را مصرف می‌کند.
- [x] Sanctum برای session-based auth.
- [x] API key برای storefront با scope، revoke و rotation.
- [x] Password hashing با Bcrypt rounds قابل تنظیم.
- [x] Password reset token hashed ذخیره می‌شود.

## ۲. Secrets & Credentials

- [x] `APP_KEY` در `.env` و خارج از git.
- [x] `ED25519_PRIVATE_KEY` فقط در backend و `.env`.
- [x] `PAYMENT_SECRET` فقط در backend و `.env`.
- [x] `DB_PASSWORD`، `REDIS_PASSWORD` در `.env`.
- [x] هیچ secret در log، audit یا response عمومی برگردانده نمی‌شود.
- [x] `storage_key` خصوصی در response افشا نمی‌شود.
- [x] API key preview فقط ۱۲ کاراکتر اول نمایش داده می‌شود.

## ۳. Headers & Transport Security

- [x] `X-Content-Type-Options: nosniff`
- [x] `X-Frame-Options: DENY`
- [x] `X-XSS-Protection: 1; mode=block`
- [x] `Referrer-Policy: strict-origin-when-cross-origin`
- [x] `Permissions-Policy: geolocation=(), microphone=(), camera=()`
- [x] `Strict-Transport-Security` در production با HTTPS.
- [x] `X-Request-Id` در تمام request/responseها.
- [x] CORS فقط برای origins معتبر.

## ۴. Input Validation & Injection Prevention

- [x] تمام ورودی‌ها با FormRequest یا validate() بررسی می‌شوند.
- [x] SQL injection: فقط Eloquent/Query Builder استفاده می‌شود.
- [x] XSS: خروجی‌ها در Vue auto-escaped هستند.
- [x] Mass assignment: `$fillable` فقط فیلدهای مجاز را شامل می‌شود.
- [x] Tenant isolation: `BelongsToTenant` روی تمام مدل‌های tenant-owned.

## ۵. Rate Limiting

- [x] Throttle روی auth endpoints.
- [x] Throttle روی API endpoints عمومی.
- [ ] Throttle بر اساس tenant برای جلوگیری از exhaustion (Phase 9).
- [ ] Throttle بر اساس IP برای endpoints حساس (Phase 9).

## ۶. Payment Security

- [x] HMAC-SHA256 برای payment callback.
- [x] Amount و currency در callback با payment ثبت شده تطبیق داده می‌شود.
- [x] Payment callback idempotent است.
- [x] Price snapshot در لحظه checkout ثبت می‌شود.
- [x] Stock reservation با row lock در checkout.
- [x] Order cancellation stock را بازمی‌گرداند.

## ۷. Logging & Audit

- [x] تمام عملیات حساس در `audit_logs` ثبت می‌شود.
- [x] Audit log append-only و hash-chained است.
- [x] Credentials و PII در audit log redact می‌شود.
- [x] `X-Request-Id` در تمام responseها وجود دارد.
- [x] Slow requests (>1s) و 5xx errors لاگ می‌شوند.
- [x] Unhandled exceptions لاگ می‌شوند.

## ۸. Data Protection

- [x] دادهٔ tenant دیگر افشا نمی‌شود؛ 404 برای route-model tenant-scoped.
- [x] PII (ایمیل، موبایل، آدرس) فقط در صورت نیاز ذخیره می‌شود.
- [x] Reset token hashed ذخیره می‌شود.
- [x] OTP challenge hashed ذخیره می‌شود.
- [x] هیچ دادهٔ حساس در response عمومی برگردانده نمی‌شود.

## ۹. Infrastructure Security

- [x] HTTPS enforced در production.
- [x] Database connection SSL/TLS.
- [x] Redis password protected.
- [x] File permissions محدود به owner.
- [x] No exec bits روی storage و cache.
- [x] `.env` در `.gitignore`.
- [x] `vendor/`، `node_modules/` در `.gitignore`.

## ۱۰. Monitoring & Alerting

- [x] Health check endpoint (`/api/v1/health`).
- [x] Request ID traceability.
- [x] Slow request logging.
- [x] 5xx error alerting.
- [x] Failed login monitoring.
- [ ] Uptime monitoring external (Phase 9).
- [ ] Error tracking integration (Sentry/Opentelemetry) (Phase 9).

## ۱۱. Pilot Readiness

- [x] Runbook استقرار و rollback.
- [x] Backup/restore scriptها و drill plan.
- [x] Incident response plan.
- [x] Security checklist نهایی.
- [x] Payment idempotency و retry تست‌ها.
- [ ] Production smoke test自动化 (Phase 9).

## نتیجه

**آمادگی پایلوت:** ✅ آماده  
**مسدودیت‌ها:** هیچ‌کدام  
**تاریخ بررسی:** ۲۰۲۶-۰۸-۱۳
