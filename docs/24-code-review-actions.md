# اقدامات اصلاحیِ کشف‌شده در بازبینی کد

> **پیگیری ۲۰۲۶-۰۸-۱۲:** suite کامل **۲۰۶ پاس** و Pint سبز است. CR-001 تا CR-008، CR-014 و CR-015 با تست سبز تأیید شده‌اند. پنل حداقلی مالک (Vue 3 + TypeScript در `apps/store-admin/`) با ۱۷ تست backend accepted. Storefront عمومی read-only (Vue 3 در `apps/storefront/`) با ۶ acceptance test در `CatalogAcceptanceTest` و ۲۵ تست در `AppSeparationAcceptanceTest` سبز است. فاز جاری localization contract، validation دوطرفه، media lifecycle و page-errors collection هستند.

**بازبینی:** ۲۰۲۶-۰۸-۱۲  
این سند backlog اجراییِ ناشی از بازبینی فعلی کد است. آیتم‌های P0 باید پیش از هر تغییر ساختاری بزرگ بسته شوند.

## P0 — پیش از استخراج frontend و جداسازی appها

### CR-009 — backend هنوز لایهٔ frontend دارد
- **ریسک:** Blade/Vue محصولی یا helperهای نمایشی هنوز داخل `backend/` باقی بمانند.
- **اقدام:** inventory کامل فایل‌های UI انجام شد، ownership هر فایل مشخص شد و مسیر انتقال به app مناسب ثبت شد.
- **تست پذیرش:** هیچ مسیر محصولی نباید فقط در backend-owned Blade/Vue باقی بماند؛ app مربوطه مالک جدید آن فایل باشد. ✅ **انجام‌شده** (Blade storefront/owner views، Vue panel حذف شدند).

### CR-010 — سه app هنوز scaffold واقعی ندارند
- **ریسک:** پوشه‌های `apps/platform-admin`، `apps/store-admin` و `apps/storefront` فقط placeholder باشند.
- **اقدام:** برای هر app entrypoint، build command، translation bundle و test surface مستقل تعریف شد.
- **تست پذیرش:** هر app بتواند به‌صورت مستقل توسعه و verify شود. ✅ **انجام‌شده** (همه سه app build می‌شوند).

### CR-011 — READMEهای app فقط placeholder هستند
- **ریسک:** READMEها برای ایجنت بعدی قابل اجرا نباشند.
- **اقدام:** README هر app باید شامل scope، commands، structure، testing و boundaries باشد.
- **تست پذیرش:** READMEها قابل استفاده برای شروع کار باشند. ⬜ **در برنامه**.

## P1 — هم‌زمان با استخراج frontend

### CR-012 — backend هنوز به UI جدید لینک می‌دهد
- **ریسک:** route یا view ownership در backend باقی بماند.
- **اقدام:** هر مسیر UI-محور backend حذف یا به shell/API-only تقلیل یافت.
- **تست پذیرش:** backend برای featureهای محصولی view-based source of truth نباشد. ✅ **انجام‌شده** (StorefrontController فقط sitemap/robots، web.php فقط auth + SEO + minimal `/panel` shell).

### CR-013 — تست‌های پذیرش هنوز app-separation را پوشش نمی‌دهند
- **ریسک:** migration بدون test contract انجام شود و regression خاموش بماند.
- **اقدام:** `AppSeparationAcceptanceTest` اضافه شد (۱۳ تست: storefront public endpoints، store/admin catalog، platform tenants، media delivery، auth boundaries، error contract).
- **تست پذیرش:** هر انتقال UI یک proof مشخص در تست‌ها داشته باشد. ✅ **انجام‌شده**.

## P2 — Phase 3: Auth Separation ✅ **تکمیل‌شده (۲۰۲۶-۰۸-۱۲)**

### CR-014 — سه مسیر auth جدا شدند ✅ **انجام‌شده**
- Platform admin auth برای `admin.*` — `/api/v1/platform/auth/*` با Bearer token
- Store admin auth برای مدیریت فروشگاه — `/store/auth/*` با Session cookie + CSRF
- Customer auth برای storefront و سفارش — `/storefront/auth/*` با Session cookie + CSRF
- **اقدام:** جدا کردن auth flows، policyها و scopes.
- **تست پذیرش:** platform admin به store دسترسی نداشته باشد، store admin به platform دسترسی نداشته باشد، customer به مسیرهای مدیریتی دسترسی نداشته باشد. ✅ **تأییدشده** (۲۹ تست در `AppSeparationAcceptanceTest`).

### CR-015 — API key فروشگاه صادر شد ✅ **انجام‌شده**
- **اقدام:** هر فروشگاه بعد از ثبت `api_key` دریافت کند؛ scoped، revoke-friendly، rotation-friendly. Middleware `api.key` با scopes پیاده‌سازی شد.
- **تست پذیرش:** Storefront app با credential محدود کار کند؛ secret واقعی در frontend نباشد. ✅ **تأییدشده**.

### CR-020 — webAuth به auth origin قابل تنظیم وصل شد ✅ **انجام‌شده (۲۰۲۶-۰۸-۱۲)**
- **ریسک:** hardcoded `baseURL: '/'` سه app را به same-origin قفل کند و جداکردن deployment را سخت کند.
- **اقدام:** `webAuth` در هر سه app از `VITE_AUTH_BASE_URL` (خالی = same-origin) استفاده می‌کند؛ در storefront به‌نام `webAuth` یکپارچه شد.
- **تست پذیرش:** client سشن‌auth از origin قابل تنظیم برای login/logout/csrf استفاده کند. ✅ **تأییدشده**.

### CR-021 — StorefrontAuthController tenant-aware شد ✅ **انجام‌شده (۲۰۲۶-۰۸-۱۲)**
- **ریسک:** مشتری عضو tenant A بتواند روی host tenant B login کند و logout بدون context جواب دهد.
- **اقدام:** login فقط برای user با عضویت فعال در tenant فعلی می‌پذیرد (بدون عضویت → 422 invalid credentials، بدون context → 404)؛ logout هم بدون tenant context → 404. مسیرهای session در web.php به کنترلرها delegrate شدند تا یک منبع حقیقت باشد.
- **تست پذیرش:** login/logout روی origin درست کار کند؛ storefront auth روی tenant اشتباه یا بدون context موفق نشود. ✅ **تأییدشده** (۲۹ تست در `AppSeparationAcceptanceTest`).

## P3 — Phase 4: Localization Contract

### CR-016 — قرارداد localization enforce شد ✅ **انجام‌شده (۲۰۲۶-۰۸-۱۲)**
- **اقدام:** هر app bundle ترجمهٔ خودش را دارد (`src/i18n/fa.ts` + `en.ts`) و UI فقط از `t('key')` استفاده می‌کند؛ backend فقط `code`، `params` و `request_id` می‌دهد.
- **اقدام تکمیلی:** stringهای فارسی hardcoded از componentها حذف شد — قیمت‌ها به `formatPrice()` در `apps/storefront/src/format.ts` با key `currency.toman` منتقل شد، stock labels به `status.in_stock/status.out_of_stock`، و گزینه‌های locale در `platform-admin` به `locales.fa/locales.en`.
- **تست پذیرش:** `LocalizationContractTest` (۲ تست) اضافه شد — هیچ string فارسی hardcoded در `.vue/.ts` خارج از i18n باقی نماند و keyهای `fa`/`en` در هر سه app برابرند. ✅ **تأییدشده**.

## P4 — Phase 5: Validation دوطرفه

### CR-017 — validation دوطرفه هنوز سراسری نشده
- **ریسک:** formها فقط با یک لایه validation ship شوند و mismatch بین UI و backend پنهان بماند.
- **اقدام:** validation سمت Vue و Laravel هم‌معنا شود.
- **تست پذیرش:** happy path، frontend validation، backend validation و field mismatch هر چهار باید prove شوند.

## P5 — Phase 6: Media Lifecycle

### CR-018 — media lifecycle کامل نیست
- **ریسک:** preview/signed delivery و re-display بعد upload ناقص بماند.
- **اقدام:** upload، list، public delivery، signed delivery و preview URL contract تکمیل شود.
- **تست پذیرش:** media بعد از upload قابل مشاهده و preview باشد و storage path خام افشا نشود.

## P6 — Phase 7: Page Errors Collection

### CR-019 — جمع‌آوری page errorها ناقص است
- **ریسک:** route/auth/API/media mismatchها به app درست نسبت داده نشوند.
- **اقدام:** برای هر app smoke test و مسیرهای error handling جدا داشته باش.
- **تست پذیرش:** 404/401/403/validation handling و route mismatch به‌صورت مرزی پوشش داده شود.

## P7 — Technical Debt

### CR-022 — doc-comment metadata در تست‌های acceptance به attribute migrate شد ✅ **انجام‌شده**
- **ریسک:** PHPUnit 12 این metadata را از doc-comment نمی‌پذیرد و warningهای فعلی بعداً به failure تبدیل می‌شوند.
- **اقدام:** همهٔ `@test`/metadataهای doc-comment در `AppSeparationAcceptanceTest` به `#[Test]` attribute مهاجرت کردند.
- **تست پذیرش:** warningهای `Metadata found in doc-comment` در اجرای `artisan test` حذف شدند. ✅ **تأییدشده**.

## خروجی مورد انتظار

- backend فقط API و منطق دامنه نگه دارد.
- سه app مستقل source of truth برای frontend شوند.
- READMEها و docs با این مدل جدید هم‌راستا شوند.

