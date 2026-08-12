# Backlog اجرایی جداسازی Appها

این سند برای ایجنت توسعه نوشته شده و باید پیش از هر refactor ساختاری خوانده شود.
مرجع معماری اصلی: `docs/26-architecture-contract.md`.

## هدف

پروژه باید به این ساختار برسد:

1. `backend` فقط API و منطق دامنه.
2. `apps/platform-admin` یک Vue app مستقل برای مدیریت کل.
3. `apps/store-admin` یک Vue app مستقل برای مدیریت فروشگاه.
4. `apps/storefront` یک Vue app مستقل برای مشتری.

همهٔ ارتباط‌ها باید API-only باشند، حتی اگر deployment روی یک دامنه باشد.

## ساختار monorepo

ساختار target در workspace فعلی باید این باشد:

```text
backend/
apps/
  platform-admin/
  store-admin/
  storefront/
docs/
prompts/
```

قواعد ساختاری:

- هر app باید entrypoint، config، env، test و build خودش را داشته باشد.
- backend نباید UI مشترک برای سه app نگه دارد.
- `backend/resources/js/panel` در نهایت باید یا حذف شود یا فقط به یک app انتقال یابد.
- هیچ app جدیدی نباید از Blade به‌عنوان shell اصلی استفاده کند.

## قوانین غیرقابل‌مذاکره

- Blade نباید منبع حقیقت هیچ appی باشد.
- هیچ UI نباید مستقیم به DB یا storage path خام وابسته شود.
- tenant فقط از Host و resolver می‌آید.
- `tenant_id` از request body/query/route پذیرفته نمی‌شود.
- هر app باید localizable باشد.
- هیچ متن فارسی hardcoded در فرم‌ها، labelها، placeholderها یا validationها مجاز نیست.
- validation باید هم در Vue و هم در Laravel وجود داشته باشد.
- فایل‌ها باید upload، list، preview, public delivery و signed delivery داشته باشند.

## ترتیب اجرا

### فاز 0 - کشف و حذف وابستگی‌های مخلوط

1. تمام routeهای `web.php` و controllerهای Blade-based را inventory کن.
2. هر routeی که UI تولید می‌کند را مشخص کن و بگو مربوط به کدام app است.
3. هر routeی که هنوز نقش API دارد ولی از web layer عبور می‌کند را علامت بزن.
4. هر صفحه یا componentی که متن hardcoded فارسی دارد را فهرست کن.
5. هر جریان auth که با app هدفش قاطی شده را مشخص کن.

### فایل‌هایی که باید در این فاز بررسی شوند

- `backend/routes/web.php`
- `backend/routes/api.php`
- `backend/app/Http/Controllers/StorefrontController.php`
- `backend/resources/views/*.blade.php`
- `backend/resources/js/panel/**`
- `backend/tests/Feature/OwnerPanelTest.php`
- `backend/tests/Feature/StorefrontTest.php`
- `backend/tests/Feature/AuthApiTest.php`
- `backend/tests/e2e/register.spec.ts`

**خروجی مورد انتظار**
- یک لیست کوتاه از فایل‌های حذف‌شدنی
- یک لیست از فایل‌های قابل‌انتقال به API
- یک لیست از صفحات/کامپوننت‌های قابل‌تقسیم به app مستقل

### فاز 1 - backend را API-only کن

1. مسیرهای Blade/HTML را از backend جدا کن.
2. برای storefront فقط API contract نگه دار.
3. برای مدیریت کل و مدیریت فروشگاه فقط endpointهای API را حفظ کن.
4. هر routeای که UI می‌سازد باید به SPA shell یا حذف کامل منتقل شود.
5. هیچ viewی نباید رفتار اصلی محصول را پیاده کند.

### معیارهای پذیرش فاز 1

- `backend/routes/web.php` دیگر route عملیاتی storefront نداشته باشد.
- `StorefrontController` دیگر `view()` برنگرداند.
- `backend/resources/views/storefront*.blade.php` منبع حقیقت نباشند.
- `backend/tests/Feature/StorefrontTest.php` فقط رفتار API را پوشش دهد.

**تست‌های لازم**
- یک تست برای هر route web که باید حذف یا shell-only شود.
- یک تست برای هر endpoint API که باید بدون Blade کار کند.
- یک تست برای اطمینان از اینکه response API به view وابسته نیست.

### خروجی این فاز

- backend فقط routeهای API و helperهای پشتیبان داشته باشد.
- پنل قدیمی `/panel` از backend حذف یا به shell جدیدِ app مربوطه منتقل شود.
- storefront عمومی دیگر از controller view-based سرویس نگیرد.

### فاز 2 - سه app مستقل بساز

#### platform-admin

- Vue 3 + TypeScript app مستقل.
- فقط برای مدیریت کل.
- auth مخصوص platform admin.
- route و build مستقل.

#### store-admin

- Vue 3 + TypeScript app مستقل.
- فقط برای مدیریت فروشگاه.
- auth مخصوص store admin.
- catalog, media, settings, publish, members flows در این app.

#### storefront

- Vue 3 + TypeScript app مستقل.
- فقط read-only و customer-facing.
- auth مشتری جدا.
- public catalog, category, product detail, later cart/checkout.

**تست‌های لازم**
- هر app باید entrypoint و build جدا داشته باشد.
- هر app باید route navigation مستقل داشته باشد.
- هر app باید از یک API client مشترک یا نسخه‌دار استفاده کند، نه مستقیم از blade state.

### فایل‌هایی که احتمالا تغییر می‌کنند

- `apps/platform-admin/**`
- `apps/store-admin/**`
- `apps/storefront/**`
- `package.json` ریشه یا workspace package manager
- `backend/package.json`
- `backend/vite.config.js`
- `backend/tsconfig.json`
- `backend/resources/js/panel/**`
- مسیرهای جدید برای `platform-admin`
- مسیرهای جدید برای `store-admin`
- مسیرهای جدید برای `storefront`

### تصمیم اجرایی فاز 2

هر app در فولدر خودش ساخته می‌شود و نباید به شکل یک namespace داخل `backend/resources/js`
بماند. این فاز فقط زمانی complete است که سه فولدر app واقعی وجود داشته باشد و هر کدام
build command مستقل داشته باشند.

### فاز 3 - auth را جدا کن

1. Platform admin auth را از store admin auth جدا کن.
2. Customer auth را از هر دو جدا کن.
3. اگر یک auth provider مشترک می‌ماند، policy و scope آن باید متفاوت باشد.
4. برای store signup، credential مخصوص فروشگاه صادر شود.
5. این credential باید scoped و قابل revoke و rotation باشد.

**تست‌های لازم**
- platform admin نباید به مسیر store دسترسی داشته باشد.
- store admin نباید به مسیر platform دسترسی داشته باشد.
- customer نباید به مسیرهای مدیریتی دسترسی داشته باشد.
- store credential باید فقط به tenant خودش scope داشته باشد.

### نکته اجرایی

- اگر فعلا یک provider مشترک نگه داشته می‌شود، policy و scope آن باید متفاوت باشد.
- هر app باید login/logout/session خود را از جریان اختصاصی خودش بگیرد.

### فاز 4 - localization contract را enforce کن

1. برای هر app، language bundle تعریف کن.
2. هیچ label / placeholder / button / validation hint فارسی hardcoded نداشته باش.
3. backend فقط `code`, `params`, `request_id` بدهد.
4. frontend متن نهایی را با translation key render کند.
5. Admin default می‌تواند `en` باشد.
6. Storefront باید locale-aware باشد.

**تست‌های لازم**
- یک تست static یا lint-like برای پیدا کردن string فارسی hardcoded در فرم‌ها.
- یک تست UI که ترجمه از key خوانده شود.
- یک تست backend که `message` را به‌جای frontend translation منبع حقیقت نکند.

### فایل‌های حساس

- `backend/resources/js/**/i18n/**`
- `backend/resources/js/**/views/**`
- `backend/lang/**`
- هر فرم جدید در هر سه app

### فاز 5 - validation دوطرفه

1. در Vue validation برای UX اضافه کن.
2. در Laravel validation نهایی را نگه دار.
3. error contract بین frontend و backend را هم‌معنا نگه دار.
4. هیچ فرم جدیدی بدون validation سمت backend پذیرفته نشود.

**تست‌های لازم**
- one happy path
- one frontend validation case
- one backend validation case
- one field-mismatch case

### قانون

- Vue validation برای UX است.
- Laravel validation منبع نهایی صحت است.
- هیچ فرم جدیدی بدون دو لایه validation نباید merge شود.

### فاز 6 - media lifecycle را کامل کن

1. upload از API.
2. list از API.
3. public delivery از API.
4. private/signed delivery از API.
5. preview در frontend فقط با URLی که API داده.
6. after upload باید قابلیت نمایش دوباره وجود داشته باشد.

**تست‌های لازم**
- upload success
- upload invalid/oversize failure
- preview/render URL presence
- public media visibility
- private media signed delivery

### قانون نمایش مجدد فایل

- API باید بعد از upload، `url` یا `signed_url` قابل مصرف برگرداند.
- UI نباید storage path خام را render کند.
- اگر فایل آپلود شد ولی قابل نمایش نبود، این فاز هنوز done نیست.

### فاز 7 - page errors را جمع کن

1. هر صفحه‌ای که fail می‌شود، root cause آن را مشخص کن.
2. route mismatch، auth mismatch، API mismatch و media mismatch را جدا بررسی کن.
3. هر صفحه را به app درست خودش منتقل کن.
4. هر shared component باید localizable و API-driven باشد.

**تست‌های لازم**
- smoke test برای هر app
- 404/401/403/validation handling
- tenant isolation

## معیار پذیرش نهایی

- backend فقط API باشد.
- سه app جدا build و run شوند.
- هر app در فولدر مستقل داخل `apps/` باشد.
- auth سه‌گانه و جدا باشد.
- API key فروشگاه scoped باشد.
- localization در همهٔ appها فعال باشد.
- هیچ متن فارسی hardcoded در فرم‌ها وجود نداشته باشد.
- فایل upload شده قابل نمایش دوباره باشد.
- همه چیز از API بگذرد، حتی در same-domain deployment.
- مستندات مرتبط باید با `docs/18-decisions.md`، `docs/22-mvp-handoff.md` و
  `docs/24-code-review-actions.md` هم‌راستا بمانند.

## ترتیب مستندسازی پس از هر فاز

1. تغییرات معماری در `docs/18-decisions.md`.
2. به‌روزرسانی وضعیت در `docs/22-mvp-handoff.md`.
3. در صورت نیاز، به‌روزرسانی `docs/24-code-review-actions.md`.
4. اگر app جدید یا مسیر جدید اضافه شد، همین backlog را هم update کن.

## برنامه اجرایی پیشنهادی

1. scaffold فولدرهای `apps/platform-admin`، `apps/store-admin` و `apps/storefront`.
2. build system monorepo را تنظیم کن تا هر app command مستقل داشته باشد.
3. UI فعلی `backend/resources/js/panel` را به app مناسب منتقل کن.
4. `web.php` را به backend-only shell/SEO حداقلی یا حذف کامل routeهای UI برسان.
5. auth، validation، localization و media contract را برای هر app جداگانه فعال کن.
6. بعد از جداشدن هر app، tests و docs همان app را مستقل نگه دار.

## بستهٔ تسک آماده برای ایجنت بعدی

اول این کار را کامل کن، بعد ادامه بده و اصلاحات را اعمال کن. ترتیب فازها اجباری است:

### Phase 3 — Auth separation

- برای `platform-admin`، `store-admin` و `storefront` auth flow جدا تعریف کن.
- اگر login/logout endpoint جدا لازم شد، همان‌جا اضافه کن.
- policy و scope را طوری تنظیم کن که هر app فقط مسیرهای خودش را ببیند.
- acceptance test:
  - platform admin نتواند به مسیرهای store دسترسی بگیرد.
  - store admin نتواند به مسیرهای platform دسترسی بگیرد.
  - customer نتواند به مسیرهای مدیریتی دسترسی بگیرد.

### Phase 4 — Localization contract enforcement

- برای هر app bundle ترجمهٔ خودش را فعال کن.
- هیچ label، placeholder، button یا validation hint فارسی hardcoded نداشته باش.
- backend فقط `code`، `params` و `request_id` برگرداند.
- acceptance test:
  - هیچ string فارسی hardcoded در فرم‌ها و componentها باقی نماند.
  - متن نهایی از translation key بیاید.

### Phase 5 — Validation دوطرفه

- validation سمت Vue را برای UX اضافه کن.
- validation نهایی سمت Laravel را نگه دار.
- contract خطا را بین frontend و backend هم‌معنا کن.
- acceptance test:
  - happy path
  - frontend validation failure
  - backend validation failure
  - field mismatch

### Phase 6 — Media lifecycle

- upload، list، public delivery، signed delivery و preview را از API کامل کن.
- بعد از upload باید URL یا signed URL قابل مصرف برگردد.
- UI نباید storage path خام را render کند.
- acceptance test:
  - upload success
  - upload invalid/oversize
  - preview URL presence
  - public media visibility
  - private media signed delivery

### Phase 7 — Page errors collection

- route mismatch، auth mismatch، API mismatch و media mismatch را جدا بررسی کن.
- هر صفحهٔ fail‌شده را به app درست خودش منتقل کن.
- acceptance test:
  - smoke test برای هر app
  - 404/401/403/validation handling
  - tenant isolation

### دستور اجرایی برای ایجنت کد نویس

ابتدا phase فعلی را تمام کن، بعد به phase بعدی برو و در پایان اصلاحات و هم‌راستاسازی docs را انجام بده. هیچ مرحله‌ای را جا ننداز:

1. phase فعلی را با acceptance test سبز ببند.
2. فقط بعد از سبزشدن، phase بعدی را شروع کن.
3. هر secret، token، credential یا storage path خام را از frontend bundle و response عمومی دور نگه دار.
4. اگر برای هر app login endpoint جدا لازم شد، auth flow را قاطی نکن و همان‌جا جداش کن.
5. بعد از هر phase، docs/22-mvp-handoff.md، docs/24-code-review-actions.md و prompts/README.md را با وضعیت واقعی به‌روزرسانی کن.

### تسک فوری بعدی ✅ **انجام‌شده (۲۰۲۶-۰۸-۱۲)**

1. `webAuth` هر app از `baseURL: '/'` خارج شد و به `VITE_AUTH_BASE_URL` (auth origin قابل تنظیم) وصل شد؛ در storefront به‌نام `webAuth` یکپارچه شد.
2. `StorefrontAuthController` tenant-aware شد — login فقط با عضویت فعال در tenant فعلی؛ logout و login بدون context → 404؛ tenant اشتباه/بدون عضویت → 422.
3. acceptance test اضافه شد:
   - login/logout روی origin درست کار می‌کند (`storefront_auth_login_works_with_tenant_context`، `storefront_auth_logout_works`، `OwnerPanelTest`).
   - storefront auth روی tenant اشتباه یا بدون context موفق نمی‌شود (`storefront_auth_login_rejects_member_of_other_tenant`، `storefront_auth_login_rejects_user_without_membership`، `storefront_auth_logout_requires_tenant_context`، `store_admin_auth_login_rejects_member_of_other_tenant`).
4. docs/22-mvp-handoff.md و docs/24-code-review-actions.md به وضعیت واقعی برگشتند (CR-020، CR-021؛ ۲۹ تست در `AppSeparationAcceptanceTest`).

### بدهی فنی بعدی ✅ **بسته شد**

1. warningهای `Metadata found in doc-comment` با مهاجرت test metadata به attributeهای PHPUnit جمع شدند.
2. مهاجرت روی `AppSeparationAcceptanceTest` انجام شد.
3. acceptance test نهایی: اجرای `artisan test` بدون warningهای doc-comment metadata. ✅ **تأییدشده**.
