# اقدامات اصلاحیِ کشف‌شده در بازبینی کد

> **پیگیری ۲۰۲۶-۰۸-۱۵:** suite کامل **۲۶۷ پاس** و Pint سبز است. CR-001 تا CR-008، CR-014 تا CR-017، CR-020 تا CR-022، CR-024 تا CR-026 با تست سبز تأیید شده‌اند. پنل حداقلی مالک و storefront عمومی read-only پذیرفته شده‌اند. Phase 3 تا Phase 9 تکمیل شده‌اند. دسته‌بندی (Category) در store-admin پیاده‌سازی و تست شد. API key با هدر `X-Store-Api-Key` برای store-admin و storefront فعال شد. SetupView به درستی فقط api_key را محلی ذخیره می‌کند.

**بازبینی:** ۲۰۲۶-۰۸-۱۳  
این سند backlog اجراییِ ناشی از بازبینی فعلی کد است. آیتم‌های P0 باید پیش از هر تغییر ساختاری بزرگ بسته شوند.

## P0 — پیش از استخراج frontend و جداسازی appها

### CR-009 — backend هنوز لایهٔ frontend دارد
- **ریسک:** Blade/Vue محصولی یا helperهای نمایشی هنوز داخل `backend/` باقی بمانند.
- **اقدام:** inventory کامل فایل‌های UI انجام شد، ownership هر فایل مشخص شد و مسیر انتقال به app مناسب ثبت شد.
- **تست پذیرش:** هیچ مسیر محصولی نباید فقط در backend-owned Blade/Vue باقی بماند؛ app مربوطه مالک جدید آن فایل باشد. ✅ **انجام‌شده**

### CR-010 — سه app هنوز scaffold واقعی ندارند
- **ریسک:** پوشه‌های `apps/platform-admin`، `apps/store-admin` و `apps/storefront` فقط placeholder باشند.
- **اقدام:** برای هر app entrypoint، build command، translation bundle و test surface مستقل تعریف شد.
- **تست پذیرش:** هر app بتواند به‌صورت مستقل توسعه و verify شود. ✅ **انجام‌شده**

### CR-011 — READMEهای app فقط placeholder هستند
- **ریسک:** READMEها برای ایجنت بعدی قابل اجرا نباشند.
- **اقدام:** README هر app باید شامل scope، commands، structure، testing و boundaries باشد.
- **تست پذیرش:** READMEها قابل استفاده برای شروع کار باشند. ⬜ **در برنامه**

## P1 — هم‌زمان با استخراج frontend

### CR-012 — backend هنوز به UI جدید لینک می‌دهد
- **ریسک:** route یا view ownership در backend باقی بماند.
- **اقدام:** هر مسیر UI-محور backend حذف یا به shell/API-only تقلیل یافت.
- **تست پذیرش:** backend برای featureهای محصولی view-based source of truth نباشد. ✅ **انجام‌شده**

### CR-013 — تست‌های پذیرش هنوز app-separation را پوشش نمی‌دهند
- **ریسک:** migration بدون test contract انجام شود و regression خاموش بماند.
- **اقدام:** `AppSeparationAcceptanceTest` اضافه شد و بعداً به attributes مهاجرت کرد.
- **تست پذیرش:** هر انتقال UI یک proof مشخص در تست‌ها داشته باشد. ✅ **انجام‌شده**

## P2 — Phase 3: Auth Separation ✅ **تکمیل‌شده**

### CR-014 — سه مسیر auth جدا شدند ✅ **انجام‌شده**
- Platform admin auth برای `admin.*`
- Store admin auth برای مدیریت فروشگاه
- Customer auth برای storefront و سفارش
- **تست پذیرش:** platform admin به store دسترسی نداشته باشد، store admin به platform دسترسی نداشته باشد، customer به مسیرهای مدیریتی دسترسی نداشته باشد. ✅ **تأییدشده**

### CR-015 — API key فروشگاه صادر شد ✅ **انجام‌شده**
- **اقدام:** هر فروشگاه بعد از ثبت `api_key` ۶۴-کاراکتری دریافت می‌کند؛ هدر `X-Store-Api-Key` استفاده می‌شود، scoped، revoke-friendly و rotation-friendly. کلید به‌صورت hash در DB ذخیره می‌شود و فقط یک بار نمایش داده می‌شود. ثبت‌نام (`/api/v1/store/register`) فقط `api_key` برمی‌گرداند و session/create نمی‌کند. صفحه setup جدا برای `store-admin` و `storefront` پیاده‌سازی شد.
- **تست پذیرش:** Storefront app با credential محدود کار کند و secret واقعی در frontend نباشد. کاربر بعد از ثبت‌نام، `api_key` را در setup وارد می‌کند و سپس می‌تواند login شود. ✅ **تأییدشده**

### CR-020 — webAuth به auth origin قابل تنظیم وصل شد ✅ **انجام‌شده**
- **اقدام:** `webAuth` در هر سه app از `VITE_AUTH_BASE_URL` استفاده می‌کند.
- **تست پذیرش:** client سشن‌auth از origin قابل تنظیم برای login/logout/csrf استفاده کند. ✅ **تأییدشده**

### CR-021 — StorefrontAuthController tenant-aware شد ✅ **انجام‌شده**
- **اقدام:** login فقط برای user با عضویت فعال در tenant فعلی می‌پذیرد؛ logout بدون tenant context رد می‌شود.
- **تست پذیرش:** login/logout روی origin درست کار کند و tenant اشتباه یا بدون context موفق نشود. ✅ **تأییدشده**

## P3 — Phase 4: Localization Contract ✅ **تکمیل‌شده**

### CR-016 — قرارداد localization enforce شد ✅ **انجام‌شده**
- **اقدام:** هر app bundle ترجمهٔ خودش را دارد و UI فقط از keyهای ترجمه استفاده می‌کند.
- **تست پذیرش:** `LocalizationContractTest` ثابت می‌کند string فارسی hardcoded باقی نمانده و keyهای `fa`/`en` هم‌راستا هستند. ✅ **تأییدشده**

## P4 — Phase 5: Validation دوطرفه ✅ **تکمیل‌شده**

### CR-017 — validation دوطرفه سراسری شد ✅ **انجام‌شده**
- **اقدام:** validation سمت Vue و Laravel هم‌معنا شد.
- **تست پذیرش:** happy path، frontend validation، backend validation و field mismatch با `ValidationDualTest` prove شدند. ✅ **تأییدشده**

## P5 — Phase 6: Media Lifecycle ✅ **تکمیل‌شده**

### CR-018 — media lifecycle کامل شد ✅ **انجام‌شده**
- **اقدام:** upload، list، public delivery، signed delivery و preview URL contract کامل شد.
- **تست پذیرش:** media بعد از upload قابل مشاهده و preview باشد و storage path خام افشا نشود. ✅ **تأییدشده**

## P6 — Phase 7: Page Errors Collection ✅ **تکمیل‌شده**

### CR-019 — جمع‌آوری page errorها کامل شد ✅ **انجام‌شده**
- **اقدام:** برای هر app smoke test و مسیرهای error handling جدا اضافه شد.
- **تست پذیرش:** 404/401/403/validation handling و route mismatch به‌صورت مرزی پوشش داده شد. ✅ **تأییدشده**

## P7 — Phase 8: Checkout / Order / Payment ✅ **تکمیل‌شده**

### CR-023 — checkout/order/payment به MVP اضافه شد ✅ **انجام‌شده**
- **اقدام:** cart، checkout، order detail و payment callback با تست‌های پذیرش پوشش داده شدند.
- **تست پذیرش:** cart add/remove/update، checkout happy path، payment callback، idempotency replay، tenant isolation و price snapshot. ✅ **تأییدشده**

## P8 — Technical Debt

### CR-022 — doc-comment metadata در تست‌های acceptance به attribute migrate شد ✅ **انجام‌شده**
- **ریسک:** PHPUnit 12 این metadata را از doc-comment نمی‌پذیرد.
- **اقدام:** همهٔ `@test`/metadataهای doc-comment در `AppSeparationAcceptanceTest` به `#[Test]` attribute مهاجرت کردند.
- **تست پذیرش:** warningهای `Metadata found in doc-comment` در اجرای `artisan test` حذف شدند. ✅ **تأییدشده**

## P9 — Phase 9: Hardening و آمادگی پایلوت

### CR-024 — observability و error tracking استاندارد شد ✅ **انجام‌شده**
- **اقدام:** `SecurityHeadersMiddleware` و `LogHttpRequests` اضافه شد. `api.log` channel در logging config اضافه شد.
- **تست پذیرش:** `Phase9ObservabilityTest` با ۳ تست پاس اضافه شد (request ID، security headers، health check). ✅ **تأییدشده**

### CR-025 — runbook، backup/restore و security checklist تکمیل شد ✅ **انجام‌شده**
- **اقدام:** `docs/29-runbook-rollback-incident.md`، `docs/30-backup-restore-recovery.md` و `docs/31-security-checklist.md` نوشته شدند.
- **تست پذیرش:** مستندات قابل اجرا و complete هستند. ✅ **تأییدشده**

### CR-026 — payment retry و idempotency نهایی شد ✅ **انجام‌شده**
- **اقدام:** تست `payment_callback_retry_with_valid_payload_succeeds` در `CheckoutOrderPaymentTest` اضافه شد.
- **تست پذیرش:** callback retry با payload معتبر موفق می‌شود و order status به `paid` تغییر می‌کند. ✅ **تأییدشده**

## خروجی مورد انتظار

- backend فقط API و منطق دامنه نگه دارد.
- سه app مستقل source of truth برای frontend شوند.
- READMEها و docs با این مدل جدید هم‌راستا بمانند.
