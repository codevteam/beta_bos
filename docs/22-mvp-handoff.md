# دستور کار مدیر پروژه برای توسعهٔ MVP

> **یادداشت اجرایی:** وضعیت جاری پروژه اتصال سه app مستقل به API واقعی و حذف backend UI باقی‌مانده است. Phase 1 storefront و Phase 2 پنل مالک مبنا شده‌اند. Phase 3 auth separation و Phase 4 localization contract تکمیل شده‌اند. فازهای بعدی به‌ترتیب: validation دوطرفه، media lifecycle و page-errors collection.

> **وضعیت اجرایی معتبر — ۲۰۲۶-۰۸-۱۲:** Catalog، media، isolation، audit، delivery و تست‌های عادی سبزند. CR-008 (اتمی‌سازی upload/media و rollback audit) با proof واقعی بسته شد. سه app frontend độc lập در `apps/` scaffold شده‌اند: `platform-admin`، `store-admin`، `storefront`. Phase 1 (storefront عمومی read-only) در حال توسعه است؛ Phase 2 (پنل مالک) قبلاً accepted؛ Phase 3 (auth separation) تکمیل و تأییدشده. اجرای کامل `artisan test` اکنون **۲۰۶ پاس** است (شامل ۲۵ تست `AppSeparationAcceptanceTest`). `pint --test` نیز سبز است. backend UI (Blade/Vue panel) حذف شده و backend فقط API-only باقی مانده.

**آخرین بازبینی:** ۲۰۲۶-۰۸-۱۲  
**وضعیت:** CR-004 تا CR-008 بسته‌اند؛ CR-014/CR-015 و CR-016 بسته شدند؛ Catalog تأیید شده، پنل مالک accepted؛ storefront عمومی read-only (Vue 3 در `apps/storefront/`) در حال توسعه.

## هدف غیرقابل‌مذاکره

تا پایان MVP، این مسیر باید کامل شود:

`مالک محصول را ثبت و منتشر می‌کند → مشتری در موبایل محصول را می‌بیند → سبد و checkout را تکمیل می‌کند → پرداخت تأیید می‌شود → مالک سفارش را در پنل پیگیری می‌کند.`

هر کار خارج از این مسیر، تا بعد از پایلوت متوقف است: marketplace، AI، افزونهٔ عمومی، POS، CRM، چندانباره، قیمت‌گذاری پیچیده، قالب‌های چندگانه و حسابداری کامل.

## وضعیت تأییدشدهٔ فعلی

### آماده و تست‌شده

- Identity، Sanctum، OTP و rate limit پایه.
- **Auth separation کامل: سه مسیر auth جدا (platform-admin، store-admin، storefront) با endpoints مخصوص هر app.**
- Tenant، دامنه، نقش‌ها، تنظیمات فروشگاه، audit و tenant isolation.
- activity event/hash chain و Ed25519 integrity signer پایه.
- Catalog API، media delivery، tenant isolation، atomicity (CR-008).
- سه app frontend مستقل: `platform-admin` (GET/POST `/platform/tenants`)، `store-admin` (product CRUD, variants, media)، `storefront` (public read-only).
- ۲۰۱ تست backend، Pint سبز.

### Phase 1 — Storefront عمومی read-only (P0) — **در حال توسعه**

**هدف:** مشتری محصول منتشرشده را در دامنهٔ فروشگاه و روی موبایل ببیند.

- APIهای عمومیِ فقط‌خواندنی: `/api/v1/public/products`، `/api/v1/public/products/{product:slug}`، `/api/v1/public/categories`
- tenant فقط از Host تعیین می‌شود؛ هیچ `tenant_id` از client پذیرفته نمی‌شود.
- draft/archived، variant غیرفعال و media private در پاسخ نمایش داده نمی‌شوند.
- Vue 3 + TypeScript + Vite در `apps/storefront/` (CSR، same-origin deploy).
- صفحات: home، products list، product detail، categories list.
- SEO پایه: `sitemap.xml`، `robots.txt` (backend-served).
- تست‌های acceptance: `CatalogAcceptanceTest` (۶ سناریو)، `AppSeparationAcceptanceTest` (۱۳ سناریو).

**شرط پایان Phase 1:** مشتری ناشناس فقط محصولات active همان tenant را می‌بیند؛ تمام acceptance tests سبزند.

### Phase 2 — پنل حداقلی مالک (P0) — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۱۱)**

**هدف:** مالک بدون API client محصول را مدیریت کند.

- Vue 3 + TypeScript + Vite در `apps/store-admin/` (SPA تحت `/panel/`).
- Sanctum session cookie + CSRF.
- کامپوننت‌ها: Login/Register، Product list/form، Variant CRUD، Media upload/list/detach/reorder، Publish.
- تست‌های backend: `OwnerPanelTest` (۱۷ سناریو شامل login/logout، CRUD محصول، variant، media، publish، RBAC، tenant isolation، مدیریت سفارش list/view/cancel).

### Phase 3 — Auth Separation (P0) — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۱۲)**

**هدف:** سه مسیر auth جدا برای platform-admin، store-admin و storefront.

- Platform admin auth: `/api/v1/platform/auth/login`، `/api/v1/platform/auth/logout` (Bearer token + platform.admin middleware)
- Store admin auth: `/store/auth/login`، `/store/auth/logout`، `/store/register` (Session cookie + CSRF + tenant.resolve + tenant.member)
- Storefront/Customer auth: `/storefront/auth/login`، `/storefront/auth/logout` (Session cookie + CSRF + tenant.resolve؛ login فقط برای user با عضویت فعال در همان tenant host معتبر است)
- OTP auth مشترک: `/api/v1/auth/otp/request`، `/api/v1/auth/otp/verify`
- API key authentication برای storefront: middleware `api.key` با scopes
- تست‌های acceptance: `AppSeparationAcceptanceTest` (۲۹ سناریو) — platform admin به store دسترسی نداشته باشد، store admin به platform دسترسی نداشته باشد، customer به مسیرهای مدیریتی دسترسی نداشته باشد، و login/logout فقط روی tenant host درست کار کند (بدون context → 404؛ tenant اشتباه/بدون عضویت → 422).

### Phase 5 — Validation دوطرفه (P0) — **مرحلهٔ بعدی**

validation سمت Vue برای UX و validation نهایی سمت Laravel برای صحت. error contract باید هم‌معنا بماند؛ هیچ فرم جدیدی بدون دو لایه validation merge نشود.

**تست‌های پذیرش Phase 5:**
- happy path
- frontend validation failure
- backend validation failure
- field mismatch

### Phase 6 — Media lifecycle (P0) — **بعد از Phase 5**

upload، list، public delivery، signed delivery و preview باید کامل شوند؛ UI نباید storage path خام را render کند.

**تست‌های پذیرش Phase 6:**
- upload success
- upload invalid/oversize
- preview URL presence
- public media visibility
- private media signed delivery

### Phase 7 — Page errors collection (P1)

### Phase 5 — عملیات پایلوت (P1)

route mismatch، auth mismatch، API mismatch و media mismatch باید جدا ثبت و به app درست نسبت داده شوند.

**تست‌های پذیرش Phase 7:**
- smoke test برای هر app
- 404/401/403/validation handling
- tenant isolation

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

## معماری Appها (docs/26-architecture-contract.md)

1. `backend` فقط API و منطق دامنه، tenant، auth، فایل، audit و delivery.
2. `apps/platform-admin` — Vue 3 app مستقل برای مدیریت کل (auth: platform admin).
3. `apps/store-admin` — Vue 3 app مستقل برای مدیریت فروشگاه (auth: store admin).
4. `apps/storefront` — Vue 3 app مستقل و read-only/customer-facing (auth: customer).

**قوانین:**
- هیچ appای به Blade وابسته نباشد.
- هر app فقط از API عمومی/privileged خودش تغذیه شود.
- deployment می‌تواند same-domain باشد، اما ارتباط API-only است.
- هر app build، env، routing و release مستقل دارد.
- backend نباید UI state نگه دارد.

## تصمیم‌های لازم از مالک محصول

- درگاه پرداخت و credential sandbox/production.
- provider پیامک و متن پیام‌های تراکنشی.
- ارسال MVP: توصیهٔ مدیریتی «رایگان یا نرخ ثابت» برای پایلوت اول.
- دامنهٔ پایه، hostname پنل و روش DNS/TLS.
- فروشگاه و محصولات واقعی پایلوت.



