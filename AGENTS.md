# Beta BOS — دستور کار عامل‌های توسعه

این فایل منبع اجرایی پروژه است. پیش از هر تغییر، آن را و سپس اسناد معرفی‌شده بخوانید.
وضعیت واقعی کد و نتیجهٔ تست‌ها بر هر ادعای قدیمی در مستندات اولویت دارد.

## ترتیب مطالعه

1. `docs/03-mvp.md`
2. `docs/22-mvp-handoff.md`
3. `docs/18-decisions.md`
4. `docs/24-code-review-actions.md`
5. prompt ماژول و، برای Catalog، `docs/25-catalog-acceptance.md`

## وضعیت و گیت فعال — ۲۰۲۶-۰۸-۰۹

Catalog API، رسانه، isolation، audit، delivery و تست‌های عادی سبزند. CR-008
(اتمی‌سازی upload/media و rollback audit) با proof واقعی بسته شد. مرحلهٔ مجاز فعلی
storefront عمومی read-only است؛ checkout، payment و عملیات پایلوت تا تکمیل معیار
پذیرش storefront ممنوع‌اند.
prototype فعلی Blade/session دیگر منبع حقیقت نیست و فقط برای بقای backward-compat
در صورتی که به Catalog API وصل باشد قابل تحمل است؛ هر مسیر بدون auth یا وابسته به
session-local state که از Catalog API جدا بماند باید حذف یا جایگزین شود.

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

## هم‌راستاسازی اسناد و پرامپت‌ها

اگر هر سند یا پرامپت هنوز مرحلهٔ فعال را «پنل مالک» نشان می‌دهد، باید آن را به
«storefront عمومی» به‌روزرسانی کند و پنل مالک را به‌عنوان مرحلهٔ پذیرفته‌شدهٔ قبلی
ذکر کند، نه مرحلهٔ جاری. این هم‌راستاسازی حداقل شامل این موارد است:

1. `docs/22-mvp-handoff.md` و `docs/24-code-review-actions.md` منبع حقیقت وضعیت‌اند.
2. `prompts/README.md` باید ترتیب توسعه را با وضعیت واقعی فعلی هم‌سو کند.
3. `prompts/05-storefront-theme.md` باید فقط برای storefront read-only بماند و
   cart/checkout/payment را به مرحلهٔ بعدی ارجاع دهد.
4. اگر سندی عدد تست یا assertion را نقل می‌کند، آن عدد باید با suite واقعی backend
   و خروجی `artisan test` و `pint --test` بازبینی شود؛ عدد قدیمی بدون proof نباید
   باقی بماند.

## قرارداد معماری مرحله‌ای

هدف نهایی پروژه چهار سطح جدا دارد:

1. `backend` فقط API و منطق دامنه، tenant، auth، فایل، audit و delivery را ارائه می‌کند.
2. `apps/platform-admin` یک Vue 3 + TypeScript app مستقل برای مدیریت کل است.
3. `apps/store-admin` یک Vue 3 + TypeScript app مستقل برای مدیریت فروشگاه است.
4. `apps/storefront` یک Vue 3 + TypeScript app مستقل و read-only/customer-facing است.

قواعد اجرایی:

- هیچ appای نباید برای کار اصلی به Blade وابسته باشد.
- هر app فقط از API عمومی/privileged خودش تغذیه می‌شود.
- deployment می‌تواند same-domain باشد، اما ارتباط باید API-only باقی بماند.
- هر app build، env، routing و release مستقل دارد.
- backend نباید UI state را نگه دارد؛ فقط session/token/cookie policy و API contract.
- monorepo target باید `backend/` و `apps/platform-admin/`، `apps/store-admin/`
  و `apps/storefront/` باشد؛ namespace مجازی یا app مشترک داخل `backend/resources/js`
  پایان کار محسوب نمی‌شود.

نسخهٔ اجرایی این قرارداد برای ایجنت توسعه در `docs/27-app-separation-backlog.md`
ثبت می‌شود و باید قبل از هر تغییر ساختاری خوانده شود.

## پشته فنی قطعی

- PHP `8.4.24`
- Laravel `12`
- PostgreSQL `16`
- Redis `7`
- Node/Vite stack برای Vue 3 + TypeScript
- Sanctum برای API/session auth، ولی با policy جدا برای platform/store/customer
- backend tests با PHPUnit و Pint

## احراز هویت

سه مسیر auth باید جدا تعریف شوند:

1. Platform admin auth برای `admin.*`
2. Store admin auth برای مدیریت فروشگاه
3. Customer auth برای storefront و سفارش

قانون‌ها:

- `tenant_id` هرگز از client پذیرفته نمی‌شود.
- `platform admin` نباید با مدل tenant-owned اشتباه شود.
- `store admin` فقط روی tenant مجاز خودش کار می‌کند.
- `customer` نباید به مسیرهای مدیریت دسترسی داشته باشد.
- هر app فقط auth flow خودش را مصرف می‌کند.

## API key فروشگاه

- هر فروشگاه بعد از ثبت باید یک `api_key` یا client credential دریافت کند.
- این کلید برای storefront app ثبت می‌شود تا بتواند به API ارتباط بگیرد.
- کلید باید scoped، قابل revoke و قابل rotation باشد.
- secret واقعی نباید در frontend به‌صورت قابل‌سوءاستفاده افشا شود؛ اگر چیزی در app ذخیره می‌شود باید public client key یا credential محدودشده باشد.

## ترجمه و محلی‌سازی

تمام appها باید localizable باشند.

- هیچ متن فارسی hardcoded در فرم‌ها، buttonها، labelها، placeholderها و validation hintها مجاز نیست.
- UI باید فقط از keyهای ترجمه و فایل‌های language bundle استفاده کند.
- backend فقط `code` و `params` و `request_id` تولید می‌کند؛ متن نهایی در frontend ترجمه می‌شود.
- پیام‌های فارسی در storefront و store-admin باید از فایل ترجمه بیایند، نه از string مستقیم در markup.
- admin UI می‌تواند `en` پیش‌فرض داشته باشد، storefront باید بر اساس locale کاربر/فروشگاه ترجمه شود.
- هر فرم باید هم validation سمت Vue داشته باشد و هم validation نهایی سمت Laravel.

## فایل و رسانه

- upload، list، reorder، detach، delete، public delivery و signed delivery همگی باید از API بگذرند.
- UI نباید storage path خام را رندر کند.
- فایل باید بعد از upload قابلیت نمایش دوباره داشته باشد؛ برای این کار API باید URL یا signed URL قابل مصرف برگرداند.
- public/private policy باید از backend بیاید و frontend فقط مصرف‌کننده باشد.

## مواردی که باید در اجرای بعدی بررسی شوند

### 1) storefront public contract

- وضعیت فعلی codebase نشان می‌دهد public endpoints برای catalog/read-only storefront
  وجود دارند.
- اگر سند یا پرامپت هنوز cart/checkout/payment را در همین مرحله فهرست می‌کند، آن بخش
  باید حذف یا به مرحلهٔ بعد منتقل شود.
- acceptance test های مرجع: `CatalogAcceptanceTest` برای visibility و tenant
  isolation، و `OwnerPanelTest` برای مسیر owner/panel.

### 2) stale progress counters

- هر عددی مثل «X test / Y assertion» که بدون ارجاع به خروجی واقعی نوشته شده، باید
  یا با proof جدید جایگزین شود یا حذف شود.
- اگر proof جدید نداریم، از عبارت‌های کیفی مثل «suite سبز است» استفاده شود، نه
  شمارندهٔ ثابت.

### 3) prompt duplication

- `prompts/README.md` باید index canonical باشد و نباید status فعال را خلاف `docs/22`
  نشان دهد.
- پرامپت‌های stage بعدی باید به‌صورت واضح gated باشند و تکرار policyها از
  `00-project-context.md` را به حداقل برسانند.

### 4) localization contract

- هیچ فرم یا componentی نباید string فارسی hardcoded داشته باشد.
- هر label/placeholder/helper/error باید از translation key بیاید.
- validation messageها باید در Vue و Laravel جداگانه ولی هم‌معنا باشند.
- هر app باید locale bundle خودش را داشته باشد.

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

1. **مرحله ۱ — storefront عمومی read-only (فعال):** Vue 3 + TypeScript برای نمایش
   محصولات active، دسته‌ها، جزئیات محصول، SEO پایه و تست visibility.
2. **مرحله ۲ — پنل حداقلی مالک (پذیرفته‌شده):** Vue 3 + TypeScript برای ورود،
   فهرست/فرم محصول، variant، media و publish؛ یک E2E سبک Owner.
3. **مرحله ۳ — سفارش و پرداخت:** فقط پس از انتخاب درگاه، sandbox و سیاست ارسال؛
   snapshot قیمت، idempotency، callback امضاشده و جلوگیری از oversell.
4. **مرحله ۴ — پایلوت:** عملیات سفارش، export/delete، TLS، backup/runbook و بستن
   CRهای باقی‌ماندهٔ staging.

هیچ مرحله‌ای پیش از عبور معیار پذیرش مرحلهٔ قبل شروع نمی‌شود.

## برنامه توسعه برای ایجنت برنامه‌نویس

- وضعیت فعلی: **storefront عمومی read-only** در حال توسعه است. پنل حداقلی مالک
  قبلاً پذیرفته شده و در backlog اجرایی به‌عنوان مرحلهٔ بعدی ثبت شده است.
- توسعه‌ی کنونی باید روی `05-storefront-theme.md` و
  `docs/27-app-separation-backlog.md` و پیاده‌سازی کنترل‌شده‌ی storefront عمومی
  متمرکز شود.
- پس از تکمیل storefront عمومی، تنها آنگاه checkout/payment آغاز شوند.
- هر write endpoint باید happy path، RBAC، tenant isolation و edge case را پوشش دهد.
- هر درخواست نباید `tenant_id` از body یا query قبول کند؛ tenant فقط از Host/tenant.resolve تعیین می‌شود.
- پنل مالک باید روی همان backend Laravel بماند و با مسیر داخلی مانند `/panel` یا `/admin`
  ارائه شود؛ نیاز به subdomain جدا یا CORS پیچیده ندارد.
- auth پنل مالک باید با `Sanctum` session cookie و CSRF protection انجام شود.
- خطاها و متن‌های UI باید مطابق `docs/21-localization.md` و قرارداد localizable
  در همین فایل، از translation key ارائه شوند؛ متن فارسی hardcoded در فرم‌ها و
  placeholderها مجاز نیست.
- قبل از تحویل هر تغییر، `backend/artisan test` و `backend/vendor/bin/pint --test` باید اجرا شوند.
- گزارش پیشرفت باید شامل وضعیت تست‌ها، موارد تکمیل‌شده و blockerهای فنی باشد.
- پس از تکمیل وظیفه، یک commit با پیام مناسب و خلاصه‌وار به زبان انگلیسی ایجاد کن و سپس تغییرات را push کن.
- اگر طراحی جدیدی لازم باشد، ابتدا آن را در یک سند کوچک بنویس و سپس پیاده‌سازی را ادامه بده.

## دستور اجرایی برای ایجنت کد نویس

اول کار فعلی را کامل کن، بعد ادامه بده و اصلاحات را اعمال کن. ترتیب زیر را به‌هم نزن:

1. `Phase 3` را کامل کن: auth separation واقعی برای `platform-admin`، `store-admin` و `storefront`.
2. بعد `Phase 4` را کامل کن: localization contract enforcement در هر سه app.
3. بعد `Phase 5` را کامل کن: validation دوطرفه Vue + Laravel برای فرم‌های فعال.
4. بعد `Phase 6` را کامل کن: media lifecycle شامل upload، list، public delivery، signed delivery و preview.
5. بعد `Phase 7` را کامل کن: page errors collection و نسبت‌دادن خطاها به app درست.
6. بعد از هر فاز، acceptance test همان فاز را اضافه کن و فقط وقتی سبز شد برو سراغ فاز بعدی.
7. هیچ secret، token، credential یا storage path خام را در frontend bundle یا response عمومی قرار نده.
8. اگر برای هر app login endpoint جدا لازم شد، همان‌جا تعریفش کن و auth flowها را قاطی نکن.
