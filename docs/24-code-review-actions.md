# اقدامات اصلاحیِ کشف‌شده در بازبینی کد

> **پیگیری ۲۰۲۶-۰۸-۱۱:** suite کامل **۱۹۴ پاس** و Pint سبز است. CR-001 تا CR-008 با تست سبز تأیید شده‌اند. پنل حداقلی مالک (Vue 3 + TypeScript در `apps/store-admin/`) با ۱۷ تست backend accepted. Storefront عمومی read-only (Vue 3 در `apps/storefront/`) با ۶ acceptance test در `CatalogAcceptanceTest` و ۱۳ تست در `AppSeparationAcceptanceTest` سبز است. Phase 1 (storefront read-only) در حال توسعه؛ Phase 3 (سفارش/پرداخت) تا تکمیل Phase 1 ممنوع.

**بازبینی:** ۲۰۲۶-۰۸-۱۱  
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

## P2 — Phase 3: Auth Separation (در برنامه)

### CR-014 — سه مسیر auth هنوز جدا نشده‌اند
- Platform admin auth برای `admin.*`
- Store admin auth برای مدیریت فروشگاه  
- Customer auth برای storefront و سفارش
- **اقدام:** جدا کردن auth flows، policyها و scopes.
- **تست پذیرش:** platform admin به store دسترسی نداشته باشد، store admin به platform دسترسی نداشته باشد، customer به مسیرهای مدیریتی دسترسی نداشته باشد.

### CR-015 — API key فروشگاه صادر نشده
- **اقدام:** هر فروشگاه بعد از ثبت `api_key` یا client credential دریافت کند؛ scoped، revoke-friendly، rotation-friendly.
- **تست پذیرش:** Storefront app با credential محدود کار کند؛ secret واقعی در frontend نباشد.

## خروجی مورد انتظار

- backend فقط API و منطق دامنه نگه دارد.
- سه app مستقل source of truth برای frontend شوند.
- READMEها و docs با این مدل جدید هم‌راستا شوند.