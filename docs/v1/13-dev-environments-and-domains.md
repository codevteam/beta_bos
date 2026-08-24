# محیط توسعه و دامنه‌ها

## کاربرد

این فایل قرارداد اجرای محلی Beta BOS را مشخص می‌کند. هدف آن نزدیک کردن domain
و مسیر درخواست در توسعه به محیط واقعی است.

## دامنه‌های core

| دامنه | مقصد |
|---|---|
| `beta-bos.test` | سایت اصلی و ثبت فروشگاه |
| `api.beta-bos.test` | همان backend API موجود |
| `admin.beta-bos.test` | پنل مدیریت پلتفرم |

## دامنه‌های فروشگاه

| ورودی | نمونه |
|---|---|
| storefront | `store1.test` |
| store-admin | `panel.store1.test` |
| media bridge | `media.store1.test` |

## وضعیت جاری پس از بازطراحی topology

T-509 تا T-521 و T-524 پذیرفته شده‌اند. فاز ۸ commerce پذیرفته شده و Phase 9
pilot فعال است. T-522 تا تأیید scope مالک محصول شروع نمی‌شود.

در production، فروشگاه می‌تواند domain واقعی یا مسیر domain مشتری داشته باشد.
در توسعه از پسوند `.test` استفاده می‌شود.

## نقش gateway

gateway یک reverse proxy است. API جدید نمی‌سازد.

درخواست زیر به همان سرویس `api` Laravel می‌رود:

```text
http://store1.test/api/v1/public/products
```

gateway Host فروشگاه را حفظ می‌کند. backend از Host برای tenant resolution
استفاده می‌کند. این درخواست نیز به همان سرویس می‌رود:

```text
http://api.beta-bos.test/api/v1/health
```

## composeها

- `docker-compose.core.yml` شامل shared edge، API، site، platform-admin، PostgreSQL و Redis است.
- `docker-compose.store1.yml` شامل store gateway مستقل، storefront، store-admin و media bridge فروشگاه اول است.
- shared edge دامنه‌های فروشگاه را به gateway مستقل store1 می‌فرستد.
- volumeهای core و store جدا هستند.

معماری نهایی این است: frontend، gateway و media bridge فروشگاه مستقل هستند؛ API،
PostgreSQL و Redis در core مرکزی باقی می‌مانند. gateway فقط reverse proxy است و
API یا منطق tenant جدید ایجاد نمی‌کند.

## hosts محلی

این خط‌ها باید در فایل hosts سیستم توسعه ثبت شوند:

```text
127.0.0.1 beta-bos.test api.beta-bos.test admin.beta-bos.test
127.0.0.1 store1.test panel.store1.test media.store1.test
127.0.0.1 register-csrf-e2e.beta-bos.test
```

> `register-csrf-e2e.beta-bos.test` فقط برای E2E test ثبت‌نام با CSRF لازم است.
> این دامنه در Playwright `register.spec.ts` استفاده می‌شود.

## ترتیب اجرا

1. hosts را ثبت کن.
2. compose core را اجرا کن.
3. compose store1 را اجرا کن.
4. `http://beta-bos.test` را برای ثبت فروشگاه باز کن.
5. پس از ثبت tenant، domainهای فروشگاه را در backend ثبت و فعال کن.
6. سپس store-admin و storefront را با tenant واقعی پذیرش کن.

## پاک‌سازی امن Docker

برای توقف محیط، فقط `docker compose down` مجاز است. این فرمان volume را حذف
نمی‌کند. `docker compose down -v`، `docker volume prune` و حذف مستقیم volumeهای
PostgreSQL، Redis یا media بدون تأیید صریح مالک ممنوع است. برای reset تست، فقط
`beta_bos_test` با بررسی نام دقیق هدف قرار گیرد؛ volume PostgreSQL حذف نشود.

## مرز امنیتی

درخواست client نباید tenant دلخواه را در body یا query تعیین کند. Host فروشگاه
باید از gateway معتبر به backend برسد. `X-Tenant-Host` فقط برای تست کنترل‌شده
مجاز است و منبع اصلی production نیست.

## proof فعلی محیط محلی

در ۲۰۲۶-۰۸-۱۸ مسیر اصلی ثبت فروشگاه تا تکمیل onboarding و platform ops اجرا شد:

1. core compose سالم اجرا شد و سه دامنهٔ core پاسخ موفق دادند.
2. ثبت فروشگاه از `http://beta-bos.test/store-register` انجام شد.
3. tenant آزمایشی با slug `store-1` ساخته شد.
4. compose فروشگاه اول با دامنه‌های `store1.test`،
   `panel.store1.test` و `media.store1.test` اجرا شد.
5. health پنل از همان gateway پاسخ موفق داد.
6. ورود store-admin از `panel.store1.test` با API key و session موفق بود.
7. rotation کلید API در پنل store-admin teste شد و کلید قبلی غیرفعال شد.
8. build هر چهار app (site، storefront، store-admin، platform-admin) سبز بود.
9. تست focused `DomainAwareAcceptanceTest` با ۵ passed (126 assertions) اضافه و اجرا شد.
10. هیچ secret، token یا storage path خام در bundleهای frontend وجود نداشت.
11. تست focused `StorefrontDomainAcceptanceTest` با ۵ passed (15 assertions) اضافه و اجرا شد:
    - catalog active از Host فروشگاه `store1.test` بازمی‌گردد.
    - محصولات draft و archived نمایش داده نمی‌شوند.
    - tenant isolation از Host فروشگاه رعایت می‌شود.
    - Host ناشناخته 404 برمی‌گرداند.
    - جزئیات محصول شامل category_id و variants فعال است.
 12. تست focused `DirectBridgeUploadTest` با ۹ passed (27 assertions) اضافه و اجرا شد:
     - owner می‌تواند upload intent را درخواست دهد.
     - upload intent عضو غیر tenant را رد می‌کند.
     - finalize با signature معتبر Bridge asset media ایجاد می‌کند.
     - finalize signature نامعتبر، hash mismatch و MIME mismatch را رد می‌کند.
     - tenant isolation در finalize رعایت می‌شود.
     - upload intent به endpoint active storage وابسته است.
     - signature نامعتبر orphan media ایجاد نمی‌کند.
 13. تست focused `StoreRecoveryAndRotationTest` با ۸ passed و `IdentityAndNotificationTest`
     با ۷ passed اجرا شد:
     - recovery با اعتبار نامعتبر رد می‌شود و کلیدهای قبلی را باطل می‌کند.
     - rotation کلید API در دامنهٔ tenant isolated عمل می‌کند.
     - docs endpoint در `/api/v1/docs/openapi` مشخصات OpenAPI را برمی‌گرداند.
     - identity کلید کاربران در tenantهای جداگانه ذخیره می‌شود.
     - identity key فعال duplicate نمی‌شود.
     - identity platform global و identity staff tenant-scoped است.
     - notification tenant-scoped است و برای tenant دیگر قابل مشاهده نیست.
      - notification delivery status و retry قابل پیگیری است.
 14. suite کامل backend با ۳۴۰ passed (1159 assertions) و Pint سبز بودند.

این proof فقط برای مسیر توسعه است و جایگزین restore drill یا پذیرش production نیست.

## گام بعدی

T-509، T-510، T-511، T-512 و T-513 پذیرش شدند. T-514 فعال‌سازی فاز ۸ commerce:
customer، cart، checkout، order، payment و shipping را پیاده‌سازی می‌کند.
