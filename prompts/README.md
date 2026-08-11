# AI Development Prompts

## وضعیت اجرایی — ۲۰۲۶-۰۸-۱۱

Catalog، media، isolation، audit، delivery و CR-008 سبزند. سه app frontend مستقل در `apps/` ساخته شده‌اند:
- `platform-admin` — مدیریت کل (GET/POST `/platform/tenants`)
- `store-admin` — مدیریت فروشگاه (product CRUD, variants, media)
- `storefront` — عمومی read-only (Vue 3 در `apps/storefront/`)

Phase 1 (storefront عمومی read-only) در حال توسعه است. Phase 2 (پنل مالک) accepted. Phase 3 (سفارش/پرداخت) تا تکمیل Phase 1 ممنوع.

**تست‌ها:** ۱۹۴ پاس backend (شامل ۱۳ تست `AppSeparationAcceptanceTest`)، Pint سبز. همه سه app build می‌شوند.

## ترتیب مجاز و اجباری توسعه

1. **Phase 1** — Storefront public read-only completion (current)
2. **Phase 3** — Auth separation (platform/store/customer)
3. **Phase 4** — API key/credential system for stores
4. `04-checkout-order-payment.md` — فقط پس از پذیرش Phase 1
5. عملیات پایلوت — پس از پذیرش sandbox پرداخت

`03-catalog.md` فقط برای defectهای Catalog. `02-foundation.md` فقط برای defect یا audit مشخص. AI content، RLS، marketplace و قابلیت‌های خارج از MVP تا پس از پایلوت ممنوع‌اند.

## روش استفاده

1. `00-project-context.md`، `docs/22-mvp-handoff.md` و prompt مربوط را با هم بدهید.
2. ایجنت ابتدا blockerها و فرض‌ها را فهرست کند؛ بدون تأیید طراحی کد ننویسد.
3. طراحی شامل قرارداد API، RBAC، isolation، threat model و acceptance باشد.
4. پس از تأیید طراحی، `09-implementation-delivery.md` را برای تحویل کوچک و تست‌محور اضافه کنید.
5. پیش از پذیرش، test focused، suite کامل و `pint --test` الزامی است.

> وضعیت فعلی: مرحلهٔ فعال **Phase 1 — storefront عمومی read-only** است.

> پس از تکمیل هر وظیفه، یک commit با پیام خلاصه و مناسب به زبان انگلیسی بزن و سپس تغییرات را push کن.

## فهرست promptها

| فایل                            | کاربرد                               |
| ------------------------------- | ------------------------------------ |
| `00-project-context.md`         | قوانین مشترک و ترتیب اجرایی MVP      |
| `02-foundation.md`              | رفع defect یا audit Foundation        |
| `03-catalog.md`                 | رفع defectهای Catalog و Media         |
| `05-storefront-theme.md`        | Storefront read-only (Phase 1 active)  |
| `10-owner-panel.md`             | پنل مالک (accepted, reference)        |
| `04-checkout-order-payment.md`  | سفارش و پرداخت (Phase 3, بعد از Phase 1) |
| `08-quality-security.md`        | بازبینی امنیت و کیفیت                |
| `09-implementation-delivery.md` | قرارداد پیاده‌سازی و تحویل           |