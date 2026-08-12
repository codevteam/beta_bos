# AI Development Prompts

## وضعیت اجرایی — ۲۰۲۶-۰۸-۱۲

Catalog، media، isolation، audit، delivery و CR-008 سبزند. سه app frontend مستقل در `apps/` ساخته شده‌اند:
- `platform-admin` — مدیریت کل (GET/POST `/platform/tenants`)
- `store-admin` — مدیریت فروشگاه (product CRUD, variants, media)
- `storefront` — عمومی read-only (Vue 3 در `apps/storefront/`)

**Phase 3 (Auth Separation) تکمیل و تأییدشده.** فاز جاری: localization contract enforcement، validation دوطرفه، media lifecycle و page-errors collection.

**تست‌ها:** ۲۱۰ پاس backend (شامل ۲۹ تست `AppSeparationAcceptanceTest`)، Pint سبز. همه سه app build می‌شوند.

Storefront/Store auth سشن‌محور tenant-aware است: login فقط با عضویت فعال در tenant host فعلی معتبر است و `webAuth` در هر سه app از `VITE_AUTH_BASE_URL` (auth origin قابل تنظیم، خالی = same-origin) استفاده می‌کند.

## ترتیب مجاز و اجباری توسعه

1. **Phase 4** — Localization contract enforcement
2. **Phase 5** — Validation دوطرفه (Vue + Laravel)
3. **Phase 6** — Media lifecycle کامل
4. **Phase 7** — Page errors collection
5. `04-checkout-order-payment.md` — فقط پس از کامل شدن این backlog

`03-catalog.md` فقط برای defectهای Catalog. `02-foundation.md` فقط برای defect یا audit مشخص. AI content، RLS، marketplace و قابلیت‌های خارج از MVP تا پس از پایلوت ممنوع‌اند.

## روش استفاده

1. `00-project-context.md`، `docs/22-mvp-handoff.md` و prompt مربوط را با هم بدهید.
2. ایجنت ابتدا blockerها و فرض‌ها را فهرست کند؛ بدون تأیید طراحی کد ننویسد.
3. طراحی شامل قرارداد API، RBAC، isolation، threat model و acceptance باشد.
4. پس از تأیید طراحی، `09-implementation-delivery.md` را برای تحویل کوچک و تست‌محور اضافه کنید.
5. پیش از پذیرش، test focused، suite کامل و `pint --test` الزامی است.

> وضعیت فعلی: **Phase 4 — Localization contract enforcement** در حال توسعه است.

> پس از تکمیل هر وظیفه، یک commit با پیام خلاصه و مناسب به زبان انگلیسی بزن و سپس تغییرات را push کن.

## فهرست promptها

| فایل                            | کاربرد                               |
| ------------------------------- | ------------------------------------ |
| `00-project-context.md`         | قوانین مشترک و ترتیب اجرایی MVP      |
| `02-foundation.md`              | رفع defect یا audit Foundation        |
| `03-catalog.md`                 | رفع defectهای Catalog و Media         |
| `05-storefront-theme.md`        | Storefront read-only و اتصال به API واقعی  |
| `10-owner-panel.md`             | پنل مالک (accepted, reference)        |
| `04-checkout-order-payment.md`  | سفارش و پرداخت (Phase 3, بعد از Phase 1) |
| `08-quality-security.md`        | بازبینی امنیت و کیفیت                |
| `09-implementation-delivery.md` | قرارداد پیاده‌سازی و تحویل           |
