# نقشه راه توسعه MVP

برنامهٔ اجرایی و قواعد تحویل ایجنت‌ها در `22-mvp-handoff.md` منبع اصلی است. این
سند یک نمای فشرده از ترتیب محصول را نگه می‌دارد.

| اولویت | مرحله | نتیجهٔ قابل‌سنجش | وابستگی |
|---|---|---|---|
| P0 | تثبیت Catalog و رسانه | API و تست برای دسته، محصول، variant و تصویر محصول | Foundation تکمیل‌شده |
| P0 | پنل حداقلی مالک | ثبت و انتشار محصول بدون API client اختصاصی | Catalog API |
| P0 | storefront عمومی read-only | نمایش محصول active همان tenant روی موبایل | Catalog API و رسانه |
| P0 | cart تا payment | سفارش sandbox با وضعیت `paid` و callback تکراری بی‌اثر | storefront و تصمیم درگاه/ارسال |
| P1 | عملیات پایلوت | پنل سفارش، اعلان، SEO، export/delete و staging | Order/Payment |
| P1 | آزمایش محدود | یک فروشگاه واقعی و سناریوی خرید کامل | عملیات پایلوت |
| Future | رشد انتخابی | گزارش، inventory ledger کامل، AI و integrationهای جدید | شواهد پایلوت |

## وضعیت فعلی

- Foundation: تکمیل و تأییدشده.
- Catalog و media: تأییدشده؛ CR-004 تا CR-008 بسته‌اند و failure-injection
  storage با CatalogAtomicityTest اثبات شده است.
- مرحلهٔ فعال: storefront عمومی read-only. پنل حداقلی مالک پذیرفته شده است.
- storefront read-only، cart، checkout، payment و عملیات پایلوت: به‌ترتیب و با
  gate مرحله‌ای پیش می‌روند؛ cart/payment تا پذیرش storefront شروع نمی‌شوند.

## Definition of Done برای هر مرحله

- معیار پذیرش مرحله قابل آزمون محقق شده باشد.
- happy path، RBAC/tenant isolation و edge case تست شده باشند.
- `artisan test` و `pint --test` سبز باشند.
- migration افزایشی و rollback آن منطقی باشد.
- تصمیم‌های جدید در `18-decisions.md` و وضعیت سند ماژول ثبت شده باشد.
- قابلیت تازهٔ خارج از MVP وارد نشده باشد.

## Backlog مرحلهٔ بعد

### storefront عمومی read-only

1. یک contract خواندنی برای home، category listing و product detail نهایی شود.
2. هر endpoint عمومی با tenant resolution از Host و بدون trust به request input
   اجرا شود.
3. فقط `active` product، variant قابل‌نمایش و media عمومی در پاسخ برگردد.
4. یک UI سادهٔ mobile-first برای home/listing/detail ساخته شود.
5. دو acceptance test جدید برای visibility و tenant isolation نگهداری شود.

### معیار خروج storefront read-only

- مشتری ناشناس فقط active content همان tenant را ببیند.
- draft، archived، inactive و private content در پاسخ عمومی ظاهر نشود.
- هیچ دادهٔ حساس، `storage_key` یا `tenant_id` از client یا response نشت نکند.
- `artisan test` و `pint --test` سبز بمانند.

### گام بعد از storefront

- cart، checkout، payment و order فقط پس از پذیرش storefront آغاز شوند.
- برای payment، provider و policy ارسال باید قبل از کدنویسی تصمیم‌گیری شود.
