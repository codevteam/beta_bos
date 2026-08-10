# AI Development Prompts

## وضعیت اجرایی — ۲۰۲۶-۰۸-۰۹

پنل حداقلی مالک و storefront عمومی read-only تأیید شده‌اند. Catalog، media delivery،
tenant isolation و CR-004 تا CR-008 با تست‌های پذیرش سبز تثبیت شده‌اند. مرحلهٔ فعال
فعلی **سفارش و پرداخت** است — fake payment adapter، checkout، callback امضاشده و
idempotency در حال پیاده‌سازی هستند.

ترتیب مجاز و اجباری توسعه:

1. `04-checkout-order-payment.md` — مرحلهٔ فعال برای سفارش و پرداخت (fake adapter).
2. `05-storefront-theme.md` — فقط برای reference storefront read-only (تمام شده).
3. عملیات پایلوت — پس از پذیرش sandbox پرداخت.

`03-catalog.md` فقط برای defectهای Catalog و `02-foundation.md` فقط برای defect یا
audit مشخص استفاده می‌شوند. AI content، RLS، marketplace و قابلیت‌های خارج از MVP
تا پس از پایلوت ممنوع‌اند.

## روش استفاده

1. `00-project-context.md`، `docs/22-mvp-handoff.md` و prompt مربوط را با هم بدهید.
2. ایجنت ابتدا blockerها و فرض‌ها را فهرست کند؛ بدون تأیید طراحی کد ننویسد.
3. طراحی شامل قرارداد API، RBAC، isolation، threat model و acceptance باشد.
4. پس از تأیید طراحی، `09-implementation-delivery.md` را برای تحویل کوچک و تست‌محور
   اضافه کنید.
5. پیش از پذیرش، test focused، suite کامل و `pint --test` الزامی است.

> وضعیت فعلی: مرحلهٔ فعال **سفارش و پرداخت** است؛ storefront عمومی read-only و
> `10-owner-panel.md` فقط به‌عنوان مرجع پذیرفته‌شدهٔ قبلی نگه داشته می‌شود.

> پس از تکمیل هر وظیفه، یک commit با پیام خلاصه و مناسب به زبان انگلیسی بزن و سپس
> تغییرات را push کن.

## فهرست promptها

| فایل                            | کاربرد                               |
| ------------------------------- | ------------------------------------ |
| `00-project-context.md`         | قوانین مشترک و ترتیب اجرایی MVP      |
| `02-foundation.md`              | رفع defect یا audit Foundation        |
| `03-catalog.md`                 | رفع defectهای Catalog و Media         |
| `05-storefront-theme.md`        | storefront read-only (accepted, reference)   |
| `10-owner-panel.md`             | پنل مالک پذیرفته‌شدهٔ قبلی                     |
| `04-checkout-order-payment.md`  | سفارش و پرداخت (مرحلهٔ فعال)                |
| `08-quality-security.md`        | بازبینی امنیت و کیفیت                |
| `09-implementation-delivery.md` | قرارداد پیاده‌سازی و تحویل           |
