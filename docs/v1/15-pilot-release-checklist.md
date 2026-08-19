# پایلوت release checklist

## کاربرد

این فایل لیست کنترل انتشار پایلوت را تعریف می‌کند. قبل از انتشار production، تمام موارد باید تأیید شوند.

## پیش‌نیازها

- [ ] Phase 8 commerce پذیرفته شده (T-514D DONE)
- [ ] T-507 restore drill اجرا شده با proof
- [ ] Suite کامل backend سبز (۳۸۹ تست)
- [ ] Pint سبز
- [ ] Build چهار app سبز
- [ ] Bundle storefront بدون secret

## امنیت

- [ ] Health check endpoint فعال (`/api/v1/health`)
- [ ] Request ID در همه responseها
- [ ] Error contract JSON با `code`، `message`، `request_id`
- [ ] Security headers فعال
- [ ] Tenant isolation تست شده
- [ ] Auth boundaries (platform/store/customer) جدا
- [ ] No API key در bundle storefront
- [ ] No secret در frontend source یا dist
- [ ] No PII در logs یا public responses

## Auth

- [ ] Customer auth با Sanctum session + CSRF
- [ ] Checkout با `auth:sanctum` + `customer` middleware
- [ ] Guest checkout رد می‌شود (401)
- [ ] Cross-tenant access رد می‌شود
- [ ] Store-admin API key auth حفظ شده
- [ ] Platform-admin auth جدا

## Commerce

- [ ] Price snapshot روی order
- [ ] Shipping fee/method/address snapshot
- [ ] Payment idempotent
- [ ] Signed callback URL
- [ ] Oversell prevention
- [ ] Order state machine کامل

## Infrastructure

- [ ] Docker compose core معتبر
- [ ] Docker compose store1 معتبر (با env vars)
- [ ] PostgreSQL local port mapping مستند
- [ ] Redis accessible
- [ ] Media storage accessible

## Backup/Restore

- [ ] Scripts backup-postgres.sh موجود
- [ ] Scripts backup-redis.sh موجود
- [ ] Scripts backup-media.sh موجود
- [ ] Scripts restore-postgres.sh موجود
- [ ] Scripts restore-redis.sh موجود
- [ ] Scripts restore-media.sh موجود
- [ ] Runbook `docs/v1/11-restore-drill-runbook.md` موجود
- [ ] Restore drill در محیط ایزوله اجرا شده

## Rollback

- [ ] Rollback procedure مستند
- [ ] Incident runbook موجود
- [ ] Escalation path مشخص

## Monitoring

- [ ] Health check logs
- [ ] Error logs
- [ ] Payment callback logs
- [ ] Order state transitions

## Release

- [ ] Git history تمیز
- [ ] No force push
- [ ] No secrets در commits
- [ ] Branch و remote مشخص
- [ ] Release manager sign-off

## Production Blockers

این موارد قبل از انتشار production باید برطرف شوند:

1. **Production-like restore drill**: اجرای runbook روی target عملیاتی
2. **TLS**: SSL certificate برای دامنه‌های production
3. **DNS**: Records برای دامنه‌های production
4. **Secrets management**: Secure secret store برای credentials
5. **Monitoring**: APM و alerting سیستم
6. **Backup storage**: Storage offline برای backups

## T-519 repository proof

- [x] `/api/v1/health` dependency checks و HTTP 503 در failure
- [x] `monitoring:check` برای health، queue، payment، notification و backup freshness
- [x] queue failure و payment callback failure با log امن ثبت می‌شوند
- [x] backup script failure با exit code و status امن قابل مشاهده است
- [ ] اتصال APM، alert channel و target عملیاتی restore — prerequisite بیرونی

## امضا

| نقش | نام | تاریخ | امضا |
|-----|-----|-------|------|
| Release Manager | | | |
| Tech Lead | | | |
| Security Review | | | |
