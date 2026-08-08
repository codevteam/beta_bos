# نقشهٔ راه توسعهٔ MVP

برنامهٔ اجرایی و قواعد تحویل ایجنت‌ها در `22-mvp-handoff.md` منبع اصلی است. این سند، نمای فشردهٔ ترتیب محصول را نگه می‌دارد.

| اولویت | مرحله | نتیجهٔ قابل‌سنجش | وابستگی |
|---|---|---|---|
| P0 | تثبیت کاتالوگ و رسانه | API و تست برای دسته، محصول، variant و تصویر محصول | Foundation تکمیل‌شده |
| P0 | پنل حداقلی مالک | ثبت و انتشار محصول بدون API client | Catalog API |
| P0 | storefront عمومی | نمایش محصول active همان tenant روی موبایل | Catalog API و رسانه |
| P0 | cart تا payment | سفارش sandbox با وضعیت `paid` و callback تکراری بی‌اثر | Storefront و تصمیم درگاه/ارسال |
| P1 | عملیات پایلوت | پنل سفارش، اعلان، SEO، export/delete و staging | Order/Payment |
| P1 | آزمایش محدود | یک فروشگاه واقعی و سناریوی خرید کامل | عملیات پایلوت |
| Future | رشد انتخابی | گزارش، inventory ledger کامل، AI و integrationهای جدید | شواهد پایلوت |

## وضعیت فعلی

- Foundation: تکمیل و تأییدشده.
- Catalog و media: تأییدشده؛ CR-004 تا CR-008 بسته‌اند و failure-injection جبران storage
  با CatalogAtomicityTest اثبات شده است.
- مرحلهٔ فعال: پنل حداقلی مالک با Vue 3 + TypeScript. یک prototype Blade/session
  بدون احراز هویت وجود دارد، اما نه Vue است، نه به Catalog API متصل است و معیار پذیرش نیست.
- storefront، cart، checkout، payment و عملیات پایلوت: شروع نشده و تا پذیرش پنل مالک ممنوع‌اند.

## Definition of Done برای هر مرحله

- معیار پذیرش مرحله قابل آزمایش محقق شده باشد.
- happy path، RBAC/tenant isolation و edge case تست شده باشند.
- `artisan test` و `pint --test` سبز باشند.
- migration افزایشی و rollback آن منطقی باشد.
- تصمیم‌های جدید در `18-decisions.md` و وضعیت سند ماژول ثبت شده باشد.
- قابلیت تازه‌ای خارج از MVP وارد نشده باشد.
