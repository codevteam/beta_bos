# AI Development Prompts

## وضعیت اجرایی — ۲۰۲۶-۰۸-۰۸

Catalog، media delivery و CR-004 تا CR-008 پذیرفته شده‌اند. `CatalogAtomicityTest`
۱۲ سناریو و ۳۷ assertion دارد؛ suite کامل ۱۳۶ تست و ۳۶۶ assertion را پاس می‌کند.

ترتیب مجاز و اجباری توسعه:

1. `10-owner-panel.md` — طراحی و سپس پیاده‌سازی پنل حداقلی مالک.
2. `05-storefront-theme.md` — فقط پس از پذیرش پنل مالک.
3. `04-checkout-order-payment.md` — فقط پس از پذیرش storefront و تعیین درگاه،
   sandbox و سیاست ارسال.
4. عملیات پایلوت — پس از پرداخت sandbox.

`03-catalog.md` فقط برای defectهای Catalog و `02-foundation.md` فقط برای defect یا
audit مشخص استفاده می‌شوند. AI content، RLS، marketplace و قابلیت‌های خارج از MVP
تا پس از پایلوت ممنوع‌اند.

## روش استفاده

1. `00-project-context.md`، `docs/22-mvp-handoff.md` و prompt ماژول را با هم بدهید.
2. ایجنت ابتدا blockerها و فرض‌ها را فهرست کند؛ بدون تأیید طراحی کد ننویسد.
3. طراحی شامل قرارداد API، RBAC، isolation، threat model و acceptance باشد.
4. پس از تأیید طراحی، `09-implementation-delivery.md` را برای تحویل کوچک و تست‌محور
   اضافه کنید.
5. پیش از پذیرش، تست focused، suite کامل و `pint --test` الزامی است.

> وضعیت فعلی: مرحلهٔ فعال پنل حداقلی مالک است و تمرکز توسعه کنونی روی `10-owner-panel.md` است.

> پس از تکمیل هر وظیفه، یک commit با پیام خلاصه و مناسب به زبان انگلیسی بزن و سپس تغییرات را push کن.

## فهرست promptها

| فایل                            | کاربرد                          |
| ------------------------------- | ------------------------------- |
| `00-project-context.md`         | قوانین مشترک و ترتیب اجرای MVP  |
| `02-foundation.md`              | رفع defect یا audit Foundation  |
| `03-catalog.md`                 | رفع defectهای Catalog و Media   |
| `10-owner-panel.md`             | پنل حداقلی مالک — مرحلهٔ فعال   |
| `05-storefront-theme.md`        | storefront پس از پنل            |
| `04-checkout-order-payment.md`  | سفارش و پرداخت پس از storefront |
| `08-quality-security.md`        | بازبینی امنیت و کیفیت           |
| `09-implementation-delivery.md` | قرارداد پیاده‌سازی و تحویل      |
