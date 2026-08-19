# فازها و مسیر پیشرفت

## کاربرد

این فایل تنها مرجع ترتیب اجرای پروژه است. فازهای v1 مستقل از شماره‌گذاری تاریخی هستند. هر فاز نتیجه، کار اصلی، وضعیت و معیار عبور دارد.

## قانون تقدم

فاز بعدی فقط پس از پذیرش فاز فعلی شروع می‌شود. قابلیت خارج از فاز فعال، وارد implementation نمی‌شود؛ ابتدا در [پارکینگ آینده](10-future-and-decisions.md) ثبت می‌شود.

## فازهای اجرایی

| فاز | نتیجه | وضعیت |
|---|---|---|
| ۰. اعتبارسنجی | مسئله، مشتری و مدل قیمت قابل دفاع | برنامه‌ای |
| ۱. پایه پلتفرم | Laravel، tenant، identity پایه، audit و API | پذیرفته‌شده |
| ۲. catalog و media | محصول، variant، visibility و media امن | پذیرفته‌شده |
| ۳. جداسازی app و auth | backend API-only و سه مسیر auth | پذیرفته‌شده با hardening |
| ۴. قرارداد frontend | localization، validation دوطرفه و error contract | پذیرفته‌شده با بررسی مداوم |
| ۵. storefront عمومی | نمایش read-only محصول فعال و SEO پایه | پذیرفته‌شده |
| ۶. پنل مالک | ورود، محصول، variant، media و publish | پذیرفته‌شده |
| ۷. onboarding و platform ops | site، recovery، identity کامل، notification و public docs | پذیرفته‌شده |
| ۸. commerce | customer، cart، checkout، order، payment و shipping | پذیرفته‌شده |
| ۹. پایلوت | QA کامل، observability، backup، restore، rollback، TLS و release | فعال |
| ۱۰. رشد | inventory، analytics، AI، theme SDK، plugin و marketplace | پارک‌شده |

## مسیر فعلی

1. ~~T-516 مسیر کامل پایلوت را از ثبت فروشگاه تا سفارش اجرا می‌کند.~~ — DONE با proof.
2. ~~T-517 محیط production را طراحی می‌کند.~~ — DONE با proof.
3. ~~T-518 مسیر deploy را آماده می‌کند.~~ — DONE با proof repository pipeline.
4. ~~T-519 monitoring و incident readiness را تکمیل می‌کند.~~ — DONE با proof repository.
5. T-523 restore drill را روی target عملیاتی اجرا می‌کند.

## معیار عبور فاز ۵

- محصول فعال برای tenant درست دیده شود.
- محصول غیرفعال دیده نشود.
- tenant دیگر 404 بگیرد.
- UI به Blade یا state محلی جدا از API وابسته نباشد.
- متن UI از translation key بیاید.
- acceptance test واقعی سبز باشد.

## معیار عبور فاز ۷

- site ثبت و recovery را انجام دهد.
- app پیش از user request، `store/info` را اجرا کند.
- identity key و scope درست enforce شود.
- اعلان email و in-app رکورد، status و retry داشته باشد.
- Swagger/OpenAPI از site قابل دسترسی باشد.

## معیار عبور فاز ۸

- قیمت در order snapshot شود.
- عملیات پرداخت idempotent باشد.
- callback امضاشده بررسی شود.
- oversell کنترل شود.
- order state machine و audit کامل باشد.

## معیار عبور فاز ۹

- runbook واقعی و قابل اجرا باشد.
- backup و restore در محیط شبیه production تمرین شود.
- RPO و RTO با proof ثبت شود.
- request ID، log امن و smoke check فعال باشد.
- owner و مسیر escalation مشخص باشد.

## وضعیت اجرایی ۲۰۲۶-۰۸-۱۸

فاز ۵ از نظر قرارداد API و نمایش read-only پذیرفته شده است. فاز ۶ از نظر backend
پذیرفته شده است و پذیرش عملی دامنهٔ پنل در محیط توسعه در T-509 انجام شده است.
فاز ۷ اکنون پذیرفته شده است؛ ثبت فروشگاه از سایت اصلی، recovery، identity،
notification و public API docs در T-512 کامل شد.

مسیر اجرای بعدی:

1. ~~T-514: فعال‌سازی فاز ۸ commerce~~ — DONE.
2. ~~T-515: آمادگی پایلوت و release hardening~~ — DONE.
3. ~~T-516: End-to-end pilot QA~~ — DONE.
4. ~~T-517: Production environment plan~~ — DONE.
5. T-518 تا T-523 مسیر deploy، monitoring، UX، security و production drill را کامل می‌کنند.

وضعیت فعلی: Phase 8 commerce پذیرفته شده است. Phase 9 پایلوت فعال است.

## اصلاح وضعیت پس از T-513 و remediation گیت پرداخت

گیت T-513 با proof واقعی عبور کرد. remediation گیت پرداخت (T-513A تا T-513F)
کامل شد: retry واقعی، signed URL موقت اجباری، هندل امن payload نامعتبر،
idempotency اتمیک و هم‌راستاسازی مدل PaymentAttempt با Option A.

T-514 و T-515 اکنون DONE هستند. فاز ۸ commerce پذیرفته شده است.

## وضعیت T-514A — فعال‌سازی customer auth و cart (۲۰۲۶-۰۸-۱۸)

T-514A با proof واقعی کامل شد. رفتار تأییدشده:

- ثبت‌نام customer فقط روی host فروشگاه (tenant.resolve) انجام می‌شود؛
  `tenant_id` از body، query یا route پذیرفته نمی‌شود و membership به tenant
  host محدود است.
- ثبت‌نام idempotent است (ایمیل تکراری → ۲۰۰ با همان user) و برای کاربر
  platform-admin رد می‌شود (۴۰۳).
- ورود customer روی host tenant خودش انجام می‌شود و روی host tenant دیگر
  شکست می‌خورد؛ هویت هرگز از مرز tenant عبور نمی‌کند.
- مسیرهای customer (`storefront/auth/*` و `cart/*`) از مسیرهای store-admin جدا
  هستند؛ customer با role=customer نمی‌تواند به `store/*` یا `platform/*` دسترسی
  داشته باشد (middleware `store.admin` و `platform.admin`).
- عملیات cart فقط برای customer احرازشده (`auth:sanctum` + `customer`) فعال
  است؛ guest و کاربر بدون membership در tenant رد می‌شوند (۴۰۱/۴۰۳).
- cart با `user_id` به tenant resolved محدود است؛ variant tenant دیگر و variant
  غیرفعال رد می‌شوند (۴۰۴) و قیمت/موجودی از variant فعال snapshot می‌شود.
- role جدید `MembershipRole::Customer` و identity قطعی
  (`user_identities.identity_key = sha256(customer:tenant:email)`) ثبت می‌شود.

Proof: ۱۹ تست focused (CustomerAuthTest ۱۱ + CartApiTest ۸) سبز، suite کامل ۳۸۴
تست (۱۵۱۱ assertion)، Pint، build هر چهار app و `git diff --check` بدون خطا.

## وضعیت T-514A-H — حذف API key از storefront و احرازشده checkout (۲۰۲۶-۰۸-۱۸)

T-514A-H و T-514B با proof واقعی کامل شدند. رفتار تأییدشده:

- `api.key` middleware از مسیرهای storefront auth، cart، checkout و customer orders حذف شد.
- storefront frontend دیگر API key ذخیره یا ارسال نمی‌کند؛ `X-Store-Api-Key` حذف شد.
- storefront از Sanctum session + CSRF برای احرازهویت customer استفاده می‌کند.
- checkout با `auth:sanctum` + `customer` middleware اجباری شد.
- guest checkout با ۴۰۱ رد می‌شود.
- `X-Session-Id` دیگر برای checkout پذیرفته نمی‌شود.
- cart فقط از authenticated customer user و current tenant resolve می‌شود.
- price snapshot، stock locking، oversell prevention، shipping snapshot،
  idempotency و payment sandbox حفظ شدند.
- signed payment callback و HMAC validation حفظ شدند.
- storefront دارای صفحات register و login با i18n کامل است.
- `RegisterView.vue` اضافه شد.

Proof: ۳۸۶ تست سبز (۱۵۱۷ assertion)، build چهار app، بدون secret یا API key
در bundle storefront.

## وضعیت T-514C — اتصال storefront UI به checkout و payment (۲۰۲۶-۰۸-۱۸)

T-514C با proof واقعی کامل شد. رفتار تأییدشده:

- CheckoutView، CartView، OrdersView و OrderDetailView به Sanctum session متصل شدند.
- checkout از `api.post('/checkout', ...)` استفاده می‌کند که از Sanctum CSRF بهره می‌برد.
- خطا ۴۰۱ به صفحه login redirect می‌شود.
- سفارش و وضعیت پرداخت از API route‌های tenant-scoped نمایش داده می‌شوند.
- checkout از FakePaymentService از طریق backend استفاده می‌کند.
- هیچ API key در bundle storefront ذخیره یا ارسال نمی‌شود.
- هر چهار app با موفقیت build می‌شوند.
- ۳۸۶ تست سبز، بدون secret در frontend bundle.

Proof: commit `8b04fd5`، ۳۸۶ تست (۱۵۳۵ assertion)، build چهار app.

کار بعدی: فاز ۹ — پایلوت readiness.

## وضعیت T-514D — shipping و تکمیل فاز ۸ (۲۰۲۶-۰۸-۱۸)

T-514D با proof واقعی کامل شد. رفتار تأییدشده:

- `ShippingService` flat rate 20000 و method `flat_rate` را برمی‌گرداند.
- CheckoutController `shipping_fee`، `shipping_method` و `shipping_address` را روی order snapshot می‌کند.
- total_amount = items_total + shipping_fee.
- checkout آدرس ارسال ناقص را با ۴۲۲ رد می‌کند.
- `SerializesOrders` فیلد `shipping_method` را به API response اضافه می‌کند.
- `CheckoutView` subtotal، shipping و total را نمایش می‌دهد.
- `OrderDetailView` shipping fee، method و address را نمایش می‌دهد.
- متن UI فقط از translation key می‌آید (en و fa).
- هیچ API key یا secret در bundle storefront وجود ندارد.

Proof: ۳۸۹ تست (۱۵۵۵ assertion)، build چهار app، ۰ secret در bundle.

وضعیت فاز ۸: **پذیرفته‌شده**.

## وضعیت T-515 — آمادگی پایلوت و release hardening (۲۰۲۶-۰۸-۱۸)

T-515 با proof واقعی کامل شد. رفتار تأییدشده:

- health endpoint، request ID، error contract و security headers بررسی شدند.
- مرزهای auth برای platform، store و customer تست شدند.
- bundleهای frontend برای secret و API key اسکن شدند.
- `docs/v1/15-pilot-release-checklist.md` ایجاد شد.
- blockerهای production در checklist باقی ماندند.

Proof: ۳۸۹ تست، Pint، build چهار app و secret scan.

## وضعیت T-517 — برنامهٔ محیط production (۲۰۲۶-۰۸-۱۸)

T-517 با proof واقعی کامل شد. رفتار تأییدشده:

- `docs/v1/17-production-environment-plan.md` ایجاد شد.
- دامنه‌های production مشخص شدند (site، API، admin، storefront، store-admin، media bridge).
- تپولوژی runtime مشخص شد (gateway، API، PostgreSQL، Redis، queue، scheduler، frontend apps، bridge).
- متغیرهای محیطی و مالکیت secret مشخص شدند.
- مرزهای شبکه (عمومی، نیمه‌خصوصی، خصوصی) تعریف شدند.
- ذخیره‌سازی مدیا (site و tenant) و backup storage مشخص شدند.
- TLS و DNS plan مشخص شد.
- صف و scheduler plan مشخص شد.
- نظارت و alert plan مشخص شد.
- backup و restore plan مشخص شد.
- release و rollback plan مشخص شد.
- blockers باز production فهرست شدند.
- Pint vendor restoration انجام شد (php zip extension فعال شد).
- Pint 266 فایل بدون خطا بررسی شد.

Proof: `docs/v1/17-production-environment-plan.md`، Pint سبز.

## مسیر فاز ۹

فاز ۹ فعال است. ترتیب اجرای بعدی:

1. ~~T-516 — End-to-end pilot QA~~ — DONE.
2. ~~T-517 — Production environment plan~~ — DONE.
3. ~~T-518 — Deployment pipeline.~~ — DONE؛ اجرای production به پیش‌نیاز عملیاتی بیرونی وابسته است.
4. ~~T-519 — Monitoring and incident readiness.~~ — DONE با proof repository.
5. ~~T-520 — UX polish.~~ — DONE با proof repository.
6. ~~T-521 — Security review~~ — DONE با proof.
7. T-522 — Pilot tenant setup — NEXT after T-521.
8. T-523 — Production restore drill — NEXT after an operational target exists.

قابلیت جدید خارج از این مسیر ابتدا در `docs/v1/10-future-and-decisions.md` ثبت شود.

## وضعیت T-519 — monitoring و incident readiness (۲۰۲۶-۰۸-۱۹)

T-519 با proof repository کامل شد. health dependency checks، scheduler پایش،
alert failure صف و backup، telemetry امن callback پرداخت و notification،
request-id محدود، و failure handling backup scriptها اضافه یا harden شدند.

Proof: focused `MonitoringReadinessTest`، ۱۳ تست و ۴۷ assertion؛ Redis restore
failure-path، ۴ تست و ۰ skipped؛ suite کامل ۴۱۱ تست و ۲۰۷۲ assertion؛ Pint؛ build
چهار app؛ secret scan؛ و syntax check شش script backup/restore. اتصال APM، alert
channel، Redis production و target عملیاتی restore prerequisite بیرونی هستند.

## وضعیت T-520 — UX polish (۲۰۲۶-۰۸-۱۹)

T-520 با proof repository کامل شد. site، store-admin و storefront اکنون navigation
موبایل ترجمه‌شده، loading، empty، error و not-found state امن، retry action،
فرم‌های قابل دسترس، focus-visible و reduced-motion دارند. متن UI از translation
key می‌آید و UI همچنان API-driven و tenant-safe است. قابلیت commerce جدید اضافه نشد.

Proof: focused `scripts/t520-ui.test.mjs`، ۱۵ تست و ۱۵ passed؛ چهار frontend build
با `npm run build --workspaces --if-present` سبز؛ suite backend، ۴۱۱ تست و ۲۰۷۲
assertion؛ Pint؛ `git diff --check`؛ secret scan؛ و بررسی build خروجی برای
aria-controls، aria-expanded، aria-busy، role، focus-visible و reduced-motion.
ترجمه خطا در ProductFormView، ApiKeysView، ProductsView، CategoriesView،
RegisterView، LoginView، CartView، CheckoutView، OrdersView و OrderDetailView
اصلاح شد. `translateBackendMessage` به storefront/http.ts اضافه شد. کلیدهای
i18n گمشده (auth.register.success، auth.reset_password.token، nav.profile،
auth.access_denied، rate_limited، validation.generic) اضافه شد.

## وضعیت T-521 — Security review نهایی (۲۰۲۶-۰۸-۱۹)

T-521 با proof repository کامل شد. بازبینی امنیت جامع برای auth، CORS، CSP،
rate limit، session، API key و media bridge انجام شد.

یافته‌ها و اصلاحات:

- `X-Tenant-Host` header override فقط در محیط local و testing فعال شد (قبل از آن
  در همه محیط‌ها فعال بود). این اصلاح از hijacking tenant resolution در
  production جلوگیری می‌کند.
- CSP از `Report-Only` به `Content-Security-Policy` (اجباری) تغییر کرد.
  `connect-src` فقط در محیط local/testing شامل originهای development است.
- شش rate limiter جدید اضافه شد: `login` (5/min)، `otp` (5/min)،
  `store-auth` (10/min)، `registration` (3/min)، `recovery` (3/min)،
  `checkout` (30/min).
- مسیرهای store auth، storefront auth، ثبت‌نام، recovery، forgot-password،
  reset-password و checkout با throttle middleware مجهز شدند.

رفتار تأییدشده:

- tenant isolation: cross-tenant API key → 403، cross-tenant media → 404،
  platform admin در tenant route → 403، customer در store-admin → 403.
- CORS: allowed origin → headers present، disallowed origin → no headers،
  preflight → 204.
- CSP: enforced (not report-only)، connect-src خالی از dev origins در production.
- API key: revoked → 401، expired → 401، invalid → 401، missing → 401.
- Unauthenticated: platform → 401، checkout → 401، cart → 401، orders → 401.
- Error contract: code + message + request_id، no stack trace leak، no app key leak.
- Session: HttpOnly cookie confirmed.
- Rate limiters: login، otp، store-auth، registration، checkout — همه configured.
- Media: expired signed URL → 403، tampered signature → 403، bridge signature
  reject → 422، oversized file → 422، disallowed MIME → 422.
- Storage endpoint: secret encrypted in DB، private IP rejected.
- Request ID: sanitized and limited، injection attempt neutralized.
- API key not in response body، me endpoint leaks no tenant context.
- Payment callback: unsigned permanent URL → 403.
- Host normalizer: IP addresses rejected.

Proof: focused `SecurityAcceptanceTest`، ۴۱ تست و ۹۱ assertion سبز؛ suite کامل
backend، ۴۵۲ تست و ۲۱۶۳ assertion؛ Pint 272 فایل؛ build چهار app (platform-admin،
site، store-admin، storefront)؛ secret scan 828 tracked files؛ `git diff --check`.

فایل‌های تغییریافته: `ResolveTenantFromHost.php`، `SecurityHeadersMiddleware.php`،
`AppServiceProvider.php`، `routes/api.php`، `tests/Feature/SecurityAcceptanceTest.php`.

شکست در بررسی امنیت وجود نداشت. riskهای پذیرفته‌شده:

- `script-src` شامل `unsafe-inline` و `unsafe-eval` است (لازم برای Vue/Vite SPA).
  نکته: nonce-based CSP در صورت نیاز قابل اضافه شدن است.
- Sanctum token expiration برای platform admin `null` است (unlimited lifetime).
  session-based auth برای store/customer با ۱۲۰ دقیقه expiry فعال است.
- TLS، DNS، secret store و production target در T-522 و T-523 بررسی می‌شوند.
