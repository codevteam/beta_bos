# دستور کار مدیر پروژه برای توسعهٔ MVP

> **یادداشت اجرایی:** وضعیت جاری پروژه روی اتصال سه app مستقل به API واقعی و حذف backend UI باقی‌مانده متمرکز است. Phase 1 storefront و Phase 2 پنل مالک مبنا شده‌اند. Phase 3 auth separation، Phase 4 localization contract، Phase 5 validation دوطرفه، Phase 6 media lifecycle، Phase 7 page-errors collection و Phase 8 checkout/order/payment تکمیل شده‌اند. فاز بعدی hardening و آمادگی پایلوت است.

> **وضعیت اجرایی معتبر — ۲۰۲۶-۰۸-۱۵:** Catalog، media، isolation، audit، delivery و تست‌های عادی سبزند. CR-008 با proof واقعی بسته شد. سه app frontend مستقل در `apps/` scaffold شده‌اند: `platform-admin`، `store-admin` و `storefront`. Phase 1 و Phase 2 پذیرفته شده‌اند. Phase 3 تا Phase 8 تکمیل شده‌اند. اجرای کامل `artisan test` اکنون **۲۶۷ پاس** است و `pint --test` نیز سبز است. backend UI حذف شده و backend فقط API-only باقی مانده است. API key با هدر `X-Store-Api-Key` برای store-admin و storefront فعال شد.

**آخرین بازبینی:** ۲۰۲۶-۰۸-۱۳  
**وضعیت:** CR-004 تا CR-008، CR-014 تا CR-017 و CR-022 بسته‌اند. storefront عمومی read-only پذیرفته شده و گام فعال فعلی hardening و آمادگی پایلوت است.

## هدف غیرقابل‌مذاکره

تا پایان MVP، این مسیر باید کامل شود:

`مالک محصول را ثبت و منتشر می‌کند → مشتری در موبایل محصول را می‌بیند → سبد و checkout را تکمیل می‌کند → پرداخت تأیید می‌شود → مالک سفارش را در پنل پیگیری می‌کند.`

هر کار خارج از این مسیر، تا بعد از پایلوت متوقف است: marketplace، AI، افزونهٔ عمومی، POS، CRM، چندانباره، قیمت‌گذاری پیچیده، قالب‌های چندگانه و حسابداری کامل.

## وضعیت تأییدشدهٔ فعلی

### آماده و تست‌شده

- Identity، Sanctum، OTP و rate limit پایه.
- Auth separation کامل: سه مسیر auth جدا برای platform-admin، store-admin و storefront.
- Tenant، دامنه، نقش‌ها، تنظیمات فروشگاه، audit و tenant isolation.
- activity event/hash chain و Ed25519 integrity signer پایه.
- Catalog API، media delivery، tenant isolation و atomicity.
- سه app frontend مستقل: `platform-admin`، `store-admin` و `storefront`.

### Phase 1 — Storefront عمومی read-only (P0) — پذیرفته‌شده

**هدف:** مشتری محصول منتشرشده را در دامنهٔ فروشگاه و روی موبایل ببیند.

- APIهای عمومیِ فقط‌خواندنی: `/api/v1/public/products`، `/api/v1/public/products/{product:slug}`، `/api/v1/public/categories`
- tenant فقط از Host تعیین می‌شود؛ هیچ `tenant_id` از client پذیرفته نمی‌شود.
- draft/archived، variant غیرفعال و media private در پاسخ نمایش داده نمی‌شوند.
- Vue 3 + TypeScript + Vite در `apps/storefront/` (CSR، same-origin deploy).
- صفحات: home، products list، product detail، categories list.
- SEO پایه: `sitemap.xml`، `robots.txt` (backend-served).

### Phase 2 — پنل حداقلی مالک (P0) — پذیرفته‌شده

**هدف:** مالک بدون API client محصول را مدیریت کند.

- Vue 3 + TypeScript + Vite در `apps/store-admin/` (SPA تحت `/panel/`).
- Sanctum session cookie + CSRF.
- کامپوننت‌ها: Login/Register، Product list/form، Variant CRUD، Media upload/list/detach/reorder، Publish.

### Phase 3 — Auth Separation (P0) — تکمیل‌شده

**هدف:** سه مسیر auth جدا برای platform-admin، store-admin و storefront.

- Platform admin auth: `/api/v1/platform/auth/login`، `/api/v1/platform/auth/logout`
- Store admin auth: `/api/v1/store/auth/login`، `/api/v1/store/auth/logout`، `/api/v1/store/register`
- Storefront/Customer auth: `/api/v1/storefront/auth/login`، `/api/v1/storefront/auth/logout`
- Password reset: `/api/v1/forgot-password`، `/api/v1/reset-password`
- OTP auth مشترک: `/api/v1/auth/otp/request`، `/api/v1/auth/otp/verify`
- API key authentication برای store-admin و storefront: هدر `X-Store-Api-Key` با `AuthenticateApiKey` middleware
- ثبت‌نام فروشگاه (`/api/v1/store/register`) فقط `api_key` برمی‌گرداند و session/create نمی‌کند.

### Phase 4 — Validation دوطرفه (P0) — تکمیل‌شده

validation سمت Vue برای UX و validation نهایی سمت Laravel برای صحت.

**تست‌های پذیرش Phase 4:**
- happy path
- frontend validation failure
- backend validation failure
- field mismatch

### Phase 5 — Localization Contract (P0) — تکمیل‌شده

هر app bundle ترجمهٔ خودش را دارد و UI فقط از keyهای ترجمه استفاده می‌کند.

**تست‌های پذیرش Phase 5:**
- no hardcoded Persian in forms
- translation key lookup
- backend returns code/params/request_id

### Phase 6 — Media Lifecycle (P0) — تکمیل‌شده

upload، list، public delivery، signed delivery و preview کامل شده‌اند؛ UI storage path خام render نمی‌کند.

**تست‌های پذیرش Phase 6:**
- upload success
- upload invalid/oversize
- preview URL presence
- public media visibility
- private media signed delivery

### Phase 7 — Page Errors Collection (P1) — تکمیل‌شده

route mismatch، auth mismatch، API mismatch و media mismatch جدا ثبت می‌شوند و به app درست نسبت داده می‌شوند.

**تست‌های پذیرش Phase 7:**
- smoke test برای هر app
- 404/401/403/validation handling
- tenant isolation
- field mismatch

### Phase 8 — Checkout / Order / Payment (P0) — تکمیل‌شده

سبد خرید، checkout و payment callback کامل شده‌اند؛ tenant isolation، auth مشتری، idempotency و snapshot قیمت رعایت می‌شوند.

**تست‌های پذیرش Phase 8:**
- cart add/remove/update
- checkout happy path
- payment callback success/failure
- idempotency replay
- tenant isolation
- auth mismatch
- price snapshot

### Phase 9 — Hardening و آمادگی پایلوت (P0) — در حال توسعه

**هدف:** production readiness برای pilot، بدون اضافه‌کردن scope جدید محصولی.

**تسک‌های ایجنت:**
1. observability پایه را یک‌دست کن: request-id، log channel مشخص و traceable error handling.
2. health check و smoke deploy را برای backend و هر سه app استاندارد کن.
3. runbook استقرار، rollback و incident response را بنویس و لینک بده.
4. backup/restore و recovery drill را مستند و قابل اجرا کن.
5. security checklist نهایی را برای auth، secrets، headers و rate limit مرور کن.
6. payment provider واقعی یا sandbox نهایی را با policy idempotency و retry validate کن.
7. هر feature خارج از MVP را از backlog فعال خارج نگه دار.

**تست‌های پذیرش Phase 9:**
- backend health check response
- smoke deployment برای backend و هر سه app
- log / trace / request-id presence
- rollback path verification
- backup restore verification
- payment retry / idempotency verification
- security header and auth sanity
- auth/session regression for three apps
- no hidden frontend dependency in backend

**ترتیب اجرا:**
1. observability و health-check
2. runbook و rollback
3. backup/restore drill
4. security hardening
5. payment sandbox validation
6. docs sync و final verification

**خروجی مورد انتظار:**
- تیم بتواند release پایلوت را با runbook روشن انجام دهد.
- failureهای اصلی قابل ردیابی و بازیابی باشند.
- هیچ scope جدیدی وارد MVP نشود.

**وضعیت:** Security headers middleware، request logging و observability tests اضافه شد. Runbook، backup/restore و security checklist مستند شدند. Suite کامل: 257 tests / 812 assertions، Pint سبز.

## قواعد اجباری برای همهٔ ایجنت‌ها

1. ابتدا `docs/03-mvp.md`، این فایل، `docs/18-decisions.md` و prompt مرتبط را بخوان.
2. migration مخرب، reset database یا refactor نامرتبط ممنوع است.
3. `tenant_id` هرگز از request پذیرفته نمی‌شود.
4. هر write endpoint: happy path، tenant isolation/RBAC و edge case.
5. دادهٔ tenant دیگر افشا نشود؛ ۴۰۴ برای route-model tenant-scoped حفظ شود.
6. به client برای قیمت، موجودی، پرداخت یا callback اعتماد نکن.
7. قبل از تحویل `artisan test` و `pint --test` را اجرا و نتیجه را گزارش کن.
8. تصمیم‌های پایدار جدید را در `18-decisions.md` ثبت کن.
9. secret، token، credentials، storage key خصوصی یا PII را در log، audit یا response برنگردان.

## معماری Appها

1. `backend` فقط API و منطق دامنه، tenant، auth، فایل، audit و delivery.
2. `apps/platform-admin` — Vue 3 app مستقل برای مدیریت کل.
3. `apps/store-admin` — Vue 3 app مستقل برای مدیریت فروشگاه.
4. `apps/storefront` — Vue 3 app مستقل و read-only/customer-facing.

**قوانین:**
- هیچ appای به Blade وابسته نباشد.
- هر app فقط از API عمومی/privileged خودش تغذیه شود.
- deployment می‌تواند same-domain باشد، اما ارتباط API-only است.
- هر app build، env، routing و release مستقل دارد.
