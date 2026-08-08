# Beta BOS — دستور کار عامل‌های توسعه

این فایل منبع اجرایی پروژه است. پیش از هر تغییر، آن را و سپس اسناد معرفی‌شده بخوانید.
وضعیت واقعی کد و نتیجهٔ تست‌ها بر هر ادعای قدیمی در مستندات اولویت دارد.

## ترتیب مطالعه

1. `docs/03-mvp.md`
2. `docs/22-mvp-handoff.md`
3. `docs/18-decisions.md`
4. `docs/24-code-review-actions.md`
5. prompt ماژول و، برای Catalog، `docs/25-catalog-acceptance.md`

## وضعیت و گیت فعال — ۲۰۲۶-۰۸-۰۸

Catalog API، رسانه، isolation، audit، delivery و تست‌های عادی سبزند. CR-008
(اتمی‌سازی upload/media و rollback audit) با proof واقعی بسته شد. مرحلهٔ مجاز فعلی
مرحلهٔ ۱، پنل حداقلی مالک است. storefront، cart، checkout و payment تا تکمیل معیار
پذیرش پنل مالک ممنوع‌اند.
prototype فعلی Blade/session فقط برای نمایش اولیه است و معیار پذیرش نیست: دسترسی
بدون احراز هویت، persistence در session و هر مسیر غیرمتصل به Catalog API باید در
پیاده‌سازی پنل واقعی حذف یا جایگزین شود.

### CR-008 — تکمیل موردنیاز — **حل‌شده**

1. در `MediaStorageService::prepareUpload()` نتیجهٔ `Storage::put()` بررسی می‌شود.
   مقدار `false` به `InvalidArgumentException` تبدیل می‌شود؛ `media_assets` یا
   `product_media` ساخته نمی‌شود.
2. برای failure `AuditLogger`، rollback state قبلی برای update Category، update
   Product، update Variant، detach Media و reorder Media اثبات شد.
3. تست جبران‌سازی با `Storage::fake()->assertMissing()` حذف واقعی همان فایل تازه را
   اثبات می‌کند.
4. transactionهای موجود حفظ شده و فقط کمترین تغییر لازم اعمال شد.

CR-008 با failure-injection tests، کل suite و Pint سبز بسته شد.

## قواعد امنیت و داده

- tenant فقط از Host و `tenant.resolve` می‌آید؛ `tenant_id` از body/query/route هرگز
  پذیرفته نمی‌شود.
- مدل‌های tenant-owned از `BelongsToTenant` استفاده می‌کنند. منبع tenant دیگر باید
  404 بدهد، نه 403.
- هر write endpoint: happy path، RBAC/tenant isolation و edge case. هر audited write:
  failure atomicity نیز لازم است.
- secret، token، credential، PII و `storage_key` خصوصی در response، log یا audit نیست.
- migration فقط additive و reversible است؛ reset، truncate و تغییر مخرب ممنوع است.
- side effect بیرون از DB باید جبران محدود و testable داشته باشد؛ هرگز فایل یا دادهٔ
  tenant دیگر را برای cleanup حذف نکن.

## روند اجرا

1. فایل‌های مرتبط و تست‌های موجود را بخوان و وضعیت را حداکثر در ۱۰ خط گزارش کن.
2. ابتدا تستی را که نقص را نشان می‌دهد اضافه یا تکمیل کن.
3. کمترین تغییر production code را اعمال کن.
4. تست focused، سپس suite کامل و Pint را اجرا کن.
5. فقط پس از سبزشدن کامل، `docs/22-mvp-handoff.md`،
   `docs/24-code-review-actions.md` و `docs/25-catalog-acceptance.md` را همسو کن.
6. پس از نهایی‌شدن کار، فقط فایل‌های مرتبط را با `git add` مرحله‌بندی کن، یک commit
   انگلیسیِ دقیق و معتبر بساز و همان commit را به شاخهٔ فعال remote push کن. قبل از
   commit/push، `git status` و remote/branch را بازبینی کن؛ `.env`، `vendor/`، cache،
   خروجی تست، secret و تغییر نامرتبط هرگز وارد commit نمی‌شوند. اگر push رد شد یا
   remote/branch مبهم بود، توقف کن و مانع را گزارش بده؛ history را بازنویسی نکن.

## دستورهای اجباری تأیید

از پوشهٔ `backend/` و با ini پروژه اجرا کنید:

```powershell
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan config:clear
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --filter=CatalogAtomicity
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' vendor\bin\pint --test
```

`bootstrap/cache/config.php` runtime state است. قبل از تشخیص شکست، config cache را
پاک کنید. `.env`، `vendor/`، cache یا خروجی تست را commit نکنید.

## نقشهٔ توسعه پس از گیت Catalog

1. **مرحله ۱ — پنل حداقلی مالک (فعال):** Vue 3 + TypeScript برای ورود، فهرست/فرم محصول،
   variant، media و publish؛ یک E2E سبک Owner.
2. **مرحله ۲ — storefront عمومی:** فقط‌خواندنی، mobile-first، نمایش محصولات active
   همان Host، SEO پایه و تست visibility.
3. **مرحله ۳ — سفارش و پرداخت:** فقط پس از انتخاب درگاه، sandbox و سیاست ارسال؛
   snapshot قیمت، idempotency، callback امضاشده و جلوگیری از oversell.
4. **مرحله ۴ — پایلوت:** عملیات سفارش، export/delete، TLS، backup/runbook و بستن
   CRهای باقی‌ماندهٔ staging.

هیچ مرحله‌ای پیش از عبور معیار پذیرش مرحلهٔ قبل شروع نمی‌شود.

## برنامه توسعه برای ایجنت برنامه‌نویس

- وضعیت فعلی: **پنل حداقلی مالک** تکمیل و تأیید شده است. توسعه‌ی کنونی باید روی
  `05-storefront-theme.md` و پیاده‌سازی کنترل‌شده‌ی storefront عمومی متمرکز شود.
- پس از تکمیل storefront عمومی، تنها آنگاه checkout/payment آغاز شوند.
- هر write endpoint باید happy path، RBAC، tenant isolation و edge case را پوشش دهد.
- هر درخواست نباید `tenant_id` از body یا query قبول کند؛ tenant فقط از Host/tenant.resolve تعیین می‌شود.
- پنل مالک باید روی همان backend Laravel بماند و با مسیر داخلی مانند `/panel` یا `/admin`
  ارائه شود؛ نیاز به subdomain جدا یا CORS پیچیده ندارد.
- auth پنل مالک باید با `Sanctum` session cookie و CSRF protection انجام شود.
- خطاها باید مطابق `docs/21-localization.md` به فارسی نمایش داده شوند.
- قبل از تحویل هر تغییر، `backend/artisan test` و `backend/vendor/bin/pint --test` باید اجرا شوند.
- گزارش پیشرفت باید شامل وضعیت تست‌ها، موارد تکمیل‌شده و blockerهای فنی باشد.
- پس از تکمیل وظیفه، یک commit با پیام مناسب و خلاصه‌وار به زبان انگلیسی ایجاد کن و سپس تغییرات را push کن.
- اگر طراحی جدیدی لازم باشد، ابتدا آن را در یک سند کوچک بنویس و سپس پیاده‌سازی را ادامه بده.
