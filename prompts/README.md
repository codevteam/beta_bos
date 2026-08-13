# AI Development Prompts

## وضعیت اجرایی — ۲۰۲۶-۰۸-۱۳

Catalog، media، isolation، audit، delivery و CR-008 سبز هستند. سه app frontend مستقل در `apps/` وجود دارند:

- `platform-admin` — مدیریت کل
- `store-admin` — مدیریت فروشگاه
- `storefront` — عمومی read-only

Phase 3 auth separation، Phase 4 localization contract، Phase 5 validation دوطرفه، Phase 6 media lifecycle، Phase 7 page errors collection، Phase 8 checkout/order/payment و Phase 9 hardening/observability تکمیل شده‌اند. فاز جاری Phase 9 یعنی آمادگی پایلوت است.

**تست‌ها:** suite کامل backend برابر **۲۵۷ پاس** است و Pint سبز است. `Phase9ObservabilityTest`، `CartApiTest`، `CheckoutOrderPaymentTest`، `OrderManagementTest` و `PageErrorSmokeTest` مرجع این وضعیت هستند.

## ترتیب مجاز و اجباری توسعه

1. `08-quality-security.md` — hardening و pilot readiness
2. `09-implementation-delivery.md` — runbook، rollout و release checklist
3. `02-foundation.md` — فقط برای defect یا audit مشخص

`03-catalog.md` فقط برای defectهای Catalog و Media است. AI content، marketplace و قابلیت‌های خارج از MVP تا بعد از پایلوت ممنوع‌اند.

## روش استفاده

1. `00-project-context.md`، `docs/22-mvp-handoff.md` و prompt مرتبط را با هم بخوان.
2. ابتدا blockerها و فرض‌ها را فهرست کن.
3. طراحی باید شامل قرارداد API، RBAC، isolation، threat model و acceptance باشد.
4. بعد از تأیید طراحی، `09-implementation-delivery.md` را برای تحویل کد و تست اضافه کن.
5. پیش از پذیرش، `artisan test` و `pint --test` الزامی است.

> وضعیت فعلی: **Phase 9 — Hardening و آمادگی پایلوت** در حال توسعه است.

> پس از تکمیل هر وظیفه، یک commit با پیام کوتاه و دقیق انگلیسی بزن و سپس تغییرات را push کن.

## فهرست promptها

| فایل | کاربرد |
| --- | --- |
| `00-project-context.md` | قوانین مشترک و ترتیب اجرایی MVP |
| `02-foundation.md` | رفع defect یا audit Foundation |
| `03-catalog.md` | رفع defectهای Catalog و Media |
| `05-storefront-theme.md` | storefront read-only و اتصال به API واقعی |
| `10-owner-panel.md` | پنل مالک، reference پذیرفته‌شده |
| `04-checkout-order-payment.md` | سفارش و پرداخت، تکمیل‌شده |
| `08-quality-security.md` | hardening و security برای پایلوت |
| `09-implementation-delivery.md` | قرارداد پیاده‌سازی و تحویل |
