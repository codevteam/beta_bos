# Backlog اجرایی جداسازی Appها

این سند برای ایجنت توسعه نوشته شده و باید پیش از هر refactor ساختاری خوانده شود. مرجع معماری اصلی: `docs/26-architecture-contract.md`.

## هدف

پروژه باید به این ساختار برسد:

1. `backend` فقط API و منطق دامنه.
2. `apps/platform-admin` یک Vue app مستقل برای مدیریت کل.
3. `apps/store-admin` یک Vue app مستقل برای مدیریت فروشگاه.
4. `apps/storefront` یک Vue app مستقل برای مشتری.

تمام ارتباط‌ها باید API-only باشند، حتی اگر deployment روی یک دامنه باشد.

## ساختار monorepo

```text
backend/
apps/
  platform-admin/
  store-admin/
  storefront/
docs/
prompts/
```

## قواعد ساختاری

- هر app باید entrypoint، config، env، build و test خودش را داشته باشد.
- backend نباید UI مشترک برای هر سه app نگه دارد.
- Blade فقط برای موارد legacy یا shell حداقلی مجاز است و نباید منبع حقیقت محصولی باشد.
- هیچ UI نباید مستقیم به DB یا storage path خام وابسته شود.
- tenant فقط از Host و resolver می‌آید.
- `tenant_id` از request body/query/route پذیرفته نمی‌شود.
- هر app باید localizable باشد.
- هیچ متن فارسی hardcoded در form، label، placeholder یا validation مجاز نیست.
- validation باید هم در Vue و هم در Laravel موجود باشد.

## فازها

### Phase 9 — Hardening و آمادگی پایلوت

#### کارهای ایجنت

1. observability پایه را یک‌دست کن: request-id، log channel مشخص، traceable error handling.
2. health check و smoke deploy برای backend و هر سه app را استاندارد کن.
3. runbook استقرار، rollback و incident response را بنویس و لینک بده.
4. backup/restore و recovery drill را مستند و قابل اجرا کن.
5. security checklist نهایی را برای auth، secrets، headers و rate limit مرور کن.
6. payment provider واقعی یا sandbox نهایی را با policy idempotency و retry validate کن.
7. هر feature خارج از MVP را از backlog فعال خارج نگه دار.

#### acceptance testها

- backend health check response
- smoke deployment برای backend و هر سه app
- log / trace / request-id presence
- rollback path verification
- backup restore verification
- payment retry / idempotency verification
- security header and auth sanity
- auth/session regression for three apps
- no hidden frontend dependency in backend

#### خروجی مورد انتظار

- تیم بتواند release پایلوت را با runbook روشن انجام دهد.
- failureهای اصلی قابل ردیابی و بازیابی باشند.
- هیچ scope جدیدی وارد MVP نشود.

#### ترتیب اجرا

1. observability و health-check
2. runbook و rollback
3. backup/restore drill
4. security hardening
5. payment sandbox validation
6. docs sync و final verification

#### وضعیت تکمیل

- `SecurityHeadersMiddleware` و `LogHttpRequests` اضافه شد.
- `api.log` channel برای observability اضافه شد.
- `Phase9ObservabilityTest` با ۳ تست پاس اضافه شد (request ID، security headers، health check).
- `docs/29-runbook-rollback-incident.md` نوشته شد.
- `docs/30-backup-restore-recovery.md` نوشته شد.
- `docs/31-security-checklist.md` نوشته شد.
- Payment retry/idempotency در `CheckoutOrderPaymentTest` با تست `payment_callback_retry_with_valid_payload_succeeds` پوشش داده شد.

## وضعیت فعلی

- Phase 3 auth separation کامل است.
- Phase 4 localization contract کامل است.
- Phase 5 validation دوطرفه کامل است.
- Phase 6 کامل است.
- Phase 7 کامل است.
- Phase 8 کامل است.
- Phase 9 در حال توسعه است.

## پیام برای ایجنت کد نویس

ابتدا Phase 9 را شروع کن: observability، runbook، backup/restore و security hardening را به‌عنوان خروجی اصلی آماده کن. بعد payment/sandbox و idempotency را برای release پایلوت validate کن. بعد از هر تغییر، docs و backlog را با وضعیت واقعی هم‌راستا کن و قبل از تحویل، `artisan test` و `pint --test` را اجرا کن.
