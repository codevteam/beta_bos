# دستور کار مدیر پروژه برای توسعهٔ MVP

> **وضعیت اجرایی معتبر — ۲۰۲۶-۰۸-۱۰:** این بخش جایگزین هر وضعیت قدیمی‌تر در همین
> سند است. Catalog و CR-004 تا CR-008 تأیید شده‌اند: `CatalogAcceptanceTest` شامل
> ۱۲ سناریو و ۳۷ assertion است و اجرای کامل **۱۹۰ تست و ۶۲۱ assertion** به‌همراه
> `pint --test` سبز است. مراحل storefront عمومی read-only و پنل حداقلی مالک تأیید شده‌اند؛
> مرحلهٔ فعال **سفارش و پرداخت** است.

> **به‌روزرسانی وضعیت — ۲۰۲۶-۰۸-۱۰ (پس از تکمیل پنل حداقلی مالک و storefront عمومی read-only، در جریان سفارش و پرداخت):** migration
> `product_media`، upload، APIهای داخلیِ دسته/محصول/variant/media و تست‌های آنها
> حاضرند. اجرای پاک `artisan test` اکنون **۱۹۰ پاس و ۶۲۱ assertion** است (شامل تست
> پذیرش Catalog با **۵ پاس و ۳۰ assertion**، پوشش negative acceptance، delivery
> رسانه، **۱۲ تست failure-injection برای CR-008**، **۴ تست برای CR-004**،
> **۹ تست برای CR-005**، **۱۲ تست جدید برای پنل مالک**، **۹ تست جدید برای storefront عمومی**،
> **۱۰ تست جدید برای checkout/order/payment با fake payment adapter** و
> **۱۲ تست جدید برای مدیریت سفارش — list/detail/cancel/expiry با RBAC و audit**).
> `pint --test` نیز سبز است.
> امروز در `backend/` اجرای کامل `artisan test` و `pint --test` تأیید شد. delivery
> رسانهٔ public و policy امضاشده/مجازشدهٔ private، storefront read-only، تراکنش
> واحدی کاتالوگ/auction و جبران storage پیاده شده‌اند. پنل حداقلی مالک با Vue 3 +
> TypeScript تحت `/panel` با Sanctum session cookie + CSRF تکمیل شده و accepted است.
> Storefront عمومی read-only با صفحه‌های Blade mobile-first، SEO پایه
> (sitemap.xml، robots.txt) و tenant isolation کامل پیاده شده و accepted است.
> سفارش و پرداخت — شامل دیتابیس، مدل، enum، fake payment service، checkout flow،
> callback امضاشده و idempotency — در حال اجرا است.
> اعلان‌های تراکنشی (بند ۶ مرحلهٔ ۳) اکنون async/retryable پیاده شده‌اند:
> ردیف `outbound_notifications` در همان transaction وضعیت سفارش/پرداخت نوشته و
> dispatch بعد از commit انجام می‌شود؛ شکست provider یا صف هرگز پرداخت را fail
> نمی‌کند. پنل مالک نیز فهرست/جزئیات سفارش و دکمهٔ لغو (فقط در وضعیت در انتظار
> پرداخت) را با `OrdersView`/`OrderDetailView` نمایش می‌دهد؛ جریان پذیرش
> list/view/cancel در `OwnerPanelTest` ثبت شده است.

**آخرین بازبینی:** ۲۰۲۶-۰۸-۱۰  
**وضعیت:** CR-004 تا CR-008 بسته‌اند؛ Catalog تأیید شده، پنل مالک و storefront read-only accepted؛
مرحلهٔ فعال **سفارش و پرداخت** است.
rollbackهای DB، خطای Storage put false و حذف واقعی فایل همان request پس از rollback
با Storage fake و assertMissing اثبات شده‌اند. پنل حداقلی مالک با Vue 3 + TypeScript
تحت `/panel` با Sanctum session cookie + CSRF پیاده شده و ۱۷ تست backend (شامل
فهرست/جزئیات/لغو سفارش) پاس است.
Storefront عمومی read-only با صفحه‌های Blade mobile-first، SEO پایه (sitemap.xml، robots.txt)
و tenant isolation کامل پیاده شده و ۹ تست acceptance پاس است.
**پیشرفت برآوردی MVP:** حدود **۵۰٪** (برآورد، نه معیار پذیرش).

## هدف غیرقابل‌مذاکره

تا پایان MVP، این مسیر باید کامل شود:

`مالک محصول را ثبت و منتشر می‌کند → مشتری در موبایل محصول را می‌بیند → سبد و checkout را تکمیل می‌کند → پرداخت تأیید می‌شود → مالک سفارش را در پنل پیگیری می‌کند.`

هر کار خارج از این مسیر، تا بعد از پایلوت متوقف است: marketplace، AI، افزونهٔ عمومی، POS، CRM، چندانباره، قیمت‌گذاری پیچیده، قالب‌های چندگانه و حسابداری کامل.

## وضعیت تأییدشدهٔ فعلی

### آماده و تست‌شده

- Identity، Sanctum، OTP و rate limit پایه.
- Tenant، دامنه، نقش‌ها، تنظیمات فروشگاه، audit و tenant isolation.
- activity event/hash chain و Ed25519 integrity signer پایه.
- گیت تاریخی Foundation: **۴۹ تست پاس، ۱۲۲ assertion** و Pint پاس بود؛ وضعیت
  کامل فعلی در ابتدای همین سند ثبت شده است.

### شروع‌شده اما تکمیل‌نشده

- APIهای عضو-محورِ Category/Product/Variant و attach/detach/reorder رسانه وجود دارند؛
  lifecycle Catalog به archive محدود است و delete endpoint ندارد.
- جریان API پذیرش Owner (دسته → محصول draft → variant فعال → دو رسانه → reorder →
  publish → بازیابی) و audit آن در `CatalogAcceptanceTest` سبز است.
- `product_media`، redaction audit، factory tenant alignment و persistence append-only
  با تست پوشش دارند.
- delivery رسانهٔ public و policy امضاشده/مجازشدهٔ private پیاده و تست شده‌اند.
- قبل از مرحلهٔ پنل، CR-008 باید update/detach/reorder و پاسخ `Storage::put() = false`
  را نیز با rollback/compensation واقعی پوشش دهد.

### انجام‌نشده

storefront، cart، checkout، customer/address، order، payment، shipping، notification، پنل سفارش، SEO، export/delete و پایلوت واقعی.

## اصلاحات الزامیِ کشف‌شده در کد

پیش از شروع endpointهای کاتالوگ، `CR-001` تا `CR-003` در `24-code-review-actions.md` باید حل شوند. پیش از staging/pilot نیز `CR-004` تا `CR-007` الزامی‌اند. این موارد بخشی از Definition of Done هستند، نه کارهای اختیاری.

## ترتیب اجرای الزامی

ایجنت نباید یک مرحلهٔ بعدی را تا تکمیل معیار پذیرش مرحلهٔ قبل شروع کند.

### مرحله ۰ — تثبیت کاتالوگ و رسانه (P0)

**هدف:** مالک با API یک دسته، محصول، variant و تصویر محصول بسازد و tenant دیگر به آن دسترسی نداشته باشد.

1. CR-008 را کامل کن: failure audit برای update Category/Product/Variant و detach/
   reorder media را اضافه و state قبلی DB را اثبات کن.
2. خروجی `false` از `Storage::put()` را fail امن کن؛ نباید asset یا pivot بسازد.
3. برای upload، rollback دیتابیس پس از storage write را با `Storage::fake()` و حذف
   واقعی فقط فایل همان request اثبات کن؛ migration یا پاک‌سازی گسترده ممنوع است.
4. lifecycle، tenant isolation و delivery موجود نباید regress کنند.

**شرط پایان:** همهٔ acceptanceهای قبلی و failure-injectionهای کامل CR-008 سبز،
`pint --test` سبز، و در هر failure هیچ mutation ناقص یا فایل orphan جدید باقی نمانده باشد.

### مرحله ۱ — پنل حداقلی مالک (P0) — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۰۹)**

**هدف:** مالک بدون API client محصول را مدیریت کند.

- Vue 3 + TypeScript + Vite: login، فهرست/فرم محصول، variant، تصویر و وضعیت انتشار.
- SPA under `/panel` روی همان backend Laravel؛ لاگین با Sanctum session cookie + CSRF.
- فقط UI کاتالوگ؛ dashboard و page builder ممنوع.
- خطاها طبق `docs/21-localization.md` به فارسی نمایش داده شوند.
- تست‌های backend (session login، CRUD محصول، variant، media) پاس هستند.

**شرط پایان:** Owner محصول دارای variant و تصویر را از پنل ایجاد و منتشر می‌کند.

### مرحله ۲ — storefront عمومی read-only (P0) — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۰۹)**

**هدف:** مشتری محصول منتشرشده را در دامنهٔ فروشگاه و روی موبایل ببیند.

- APIهای عمومیِ فقط‌خواندنی بساز؛ tenant فقط از Host تعیین شود.
- خانه، فهرست دسته/محصول، جزئیات، تصویر، قیمت و موجودی با یک قالب mobile-first.
- draft/archived، variant غیرفعال و رسانهٔ خصوصی نمایش داده نشوند.
- تست visibility و tenant isolation برای هر endpoint عمومی.
- برای مرحلهٔ بعد، حداقل یک مسیر عمومیِ خواندنی برای home/listing/detail و یک مسیر سادهٔ SEO پایه (title/meta/robots/sitemap) پیاده شود.

**برنامه عملی مرحله بعد (محدود و قابل اجرا):**

1. یک endpoint عمومیِ خواندنی برای list محصولات active همان tenant اضافه شود.
2. یک endpoint عمومیِ خواندنی برای detail محصول active همان tenant با variant‌های publishable و media public اضافه شود.
3. یک endpoint عمومیِ خواندنی برای list دسته‌ها با محصولات active همان tenant اضافه شود.
4. یک صفحهٔ سادهٔ storefront با Vue 3 + TypeScript یا Blade/SSR اولیه برای نمایش این داده‌ها ایجاد شود.
5. تست‌های acceptance برای visibility، tenant isolation و عدم نمایش draft/private content افزوده شود.

**شرط پایان:** مشتری ناشناس فقط محصولات active همان tenant را می‌بیند و یک صفحهٔ عمومیِ ساده برای مشاهدهٔ محصول و دسته در دسترس است.

### مرحله ۳ — سفارش و پرداخت (P0؛ پس از پذیرش storefront read-only) — **در حال اجرا**

**هدف:** یک سفارش sandbox از سبد تا `paid` ایجاد شود و مالک آن را ببیند.

**وضعیت backend تا اینجا:** checkout با fake adapter و idempotency، callback امضاشده،
state machine سفارش (`OrderStatus`) و مدیریت سفارش سمت فروشگاه — لیست/جزئیات/cancel با
RBAC (`tenant.role:owner,manager,order_operator`)، لغو و بازگشت موجودی، انقضای
سفارش‌های pending، audit بدون دادهٔ حساس — پیاده و با `OrderManagementTest`
(۱۲ سناریو) سبز است.

1. ابتدا نام درگاه، sandbox، سیاست ارسال و provider پیامک را از مالک محصول بگیر. در نبود تصمیم، فقط fake adapter/interface بساز.
2. Cart، customer/address، shipping نرخ ساده، order/order line snapshot و state machine را بساز.
3. قیمت فقط server-side باشد؛ checkout و آغاز پرداخت idempotency key داشته باشند.
4. callback امضاشده، verify‌شونده و تکرارپذیر بساز؛ callback تکراری نباید رکورد دوم تولید کند.
5. stock quantity فقط در transaction سفارش تغییر کند؛ oversell، cancel و timeout تست شوند. ledger کامل بعد از پایلوت است؛ audit موجودی اکنون الزامی است.
6. اعلان پرداخت/تغییر وضعیت asynchronous و retryable باشد؛ شکست آن پرداخت را fail نکند.

**شرط پایان:** پرداخت sandbox به `paid` برسد، در پنل دیده شود و callback تکراری بی‌اثر باشد.

### مرحله ۴ — عملیات پایلوت (P1)

- ابتدا `CR-004` تا `CR-007` را تکمیل کن.
- پنل فهرست و تغییر وضعیت سفارش.
- export محصول/سفارش و فرایند حذف داده.
- SEO پایه: URL، title/meta، sitemap و robots.
- health/readiness، صف retry، backup/runbook و staging با TLS.
- راه‌اندازی یک فروشگاه واقعی و اجرای سناریوی پذیرش کامل.

## قواعد اجباری برای همهٔ ایجنت‌ها

1. ابتدا `docs/03-mvp.md`، این فایل، `docs/18-decisions.md` و prompt مرتبط را بخوان.
2. migration مخرب، reset database یا refactor نامرتبط ممنوع است.
3. `tenant_id` هرگز از request پذیرفته نمی‌شود.
4. هر write endpoint: happy path، tenant isolation/RBAC و edge case؛ پرداخت همچنین duplicate/concurrent path.
5. دادهٔ tenant دیگر افشا نشود؛ ۴۰۴ برای route-model tenant-scoped حفظ شود مگر تصمیم ثبت‌شده‌ای خلاف آن باشد.
6. به client برای قیمت، موجودی، پرداخت یا callback اعتماد نکن.
7. قبل از تحویل `artisan test` و `pint --test` را اجرا و نتیجه را گزارش کن.
8. تصمیم‌های پایدار جدید را در `18-decisions.md` و وضعیت سند ماژول را به‌روزرسانی کن.
9. secret، token، credentials، storage key خصوصی یا PII را در log، audit یا response برنگردان.

## تصمیم‌های لازم از مالک محصول

- درگاه پرداخت و credential sandbox/production.
- provider پیامک و متن پیام‌های تراکنشی.
- ارسال MVP: توصیهٔ مدیریتی «رایگان یا نرخ ثابت» برای پایلوت اول است.
- دامنهٔ پایه، hostname پنل و روش DNS/TLS.
- فروشگاه و محصولات واقعی پایلوت.
