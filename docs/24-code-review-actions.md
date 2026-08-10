# اقدامات اصلاحیِ کشف‌شده در بازبینی کد

> **پیگیری ۲۰۲۶-۰۸-۱۰:** suite کامل **۱۹۰ پاس / ۶۲۱ assertion** و Pint سبز است.
> CR-001 تا CR-008 و CR-004 تا CR-007 با تست سبز تأیید شده‌اند.
> پنل حداقلی مالک (Vue 3 + TypeScript + Sanctum session) با ۱۷ تست backend پاس است؛ accepted
> (شامل جریان پذیرش list/view/cancel سفارش که در `OwnerPanelTest` ثبت شده است).
> storefront عمومی read-only با ۹ acceptance test جدید برای visibility، tenant isolation و صفحات عمومی نیز سبز و accepted است.
> سفارش و پرداخت در حال اجرا؛ ۱۰ تست جدید برای checkout/order/payment با fake payment adapter و callback امضاشده و ۱۲ تست مدیریت سفارش (list/detail/cancel/expiry با RBAC و audit) سبز هستند؛
> اعلان‌های تراکنشی async/retryable با `OrderNotificationTest` (۵ تست) اضافه شده‌اند و شکست آن‌ها هرگز پرداخت را fail نمی‌کند.

**بازبینی:** ۲۰۲۶-۰۸-۰۷  
این سند backlog اجراییِ ناشی از بازبینی فعلی کد است. آیتم‌های P0 باید پیش از پایلوت و آیتم‌های P1 پیش از production حل شوند. تا زمان حل، ادعای متناظر در سایر docs قطعی تلقی نمی‌شود.

## P0 — پیش از ساخت API کاتالوگ و پنل

### CR-001 — AuditLogger واقعاً redaction انجام نمی‌دهد — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

در `AuditLogger` داده‌های `before` و `after` بدون پالایش ذخیره می‌شوند، در حالی که مستندات redaction را وعده داده‌اند.

- **ریسک:** ثبت ناخواستهٔ password، token، credential درگاه/SMS، header یا PII در audit.
- **اقدام:** یک sanitizer بازگشتی با deny-list کلیدها و حذف/ماسک‌کردن مقادیر حساس اضافه شود؛ فقط payloadهای allow-listed به audit ارسال شوند.
- **تست پذیرش:** هیچ secret یا کلید حساس در رکورد audit ذخیره نشود؛ payload تو در تو نیز پالایش شود.

### CR-002 — factoryهای کاتالوگ قابل اتکا نیستند — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

- `CategoryFactory` از `Str` بدون import استفاده می‌کند.
- `ProductVariantFactory` می‌تواند tenant مستقل از tenant محصول بسازد.

**اقدام:** اصلاح factoryها و افزودن testهایی که tenant یکسان محصول، variant و media را اثبات کنند.

### CR-003 — قرارداد رسانه ناقص است — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

`MediaAsset::owner()` رابطهٔ polymorphic تعریف کرده، اما migration ستون‌های مالک منطقی ندارد و ارتباط `product_media` نیز وجود ندارد.

**اقدام:** پیش از upload/API، رابطهٔ `product_media` با tenant isolation و ترتیب نمایش (توصیه‌شده) یا polymorphic schema کامل را با migration افزایشی انتخاب و ثبت کن.

### CR-008 — proof جبران‌سازی storage برای Catalog ناقص است — **حل‌شده (۲۰۲۶-۰۸-۰۸)**

Controllerهای Catalog و ProductMedia اکنون از `DB::transaction()` استفاده می‌کنند و
testهای create/attach/update/detach/reorder با failure-injection موجود هستند.
`prepareUpload()` خروجی `Storage::put()` را بررسی و `false` را به `InvalidArgumentException`
تبدیل می‌کند. جبران storage در صورت شکست DB یا audit پیاده شده و با
`Storage::fake()->assertMissing()` تست شده است.

## P1 — پیش از staging/pilot

### پنل حداقلی مالک — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۱۰)**

پنل حداقلی مالک با Vue 3 + TypeScript + Vite پیاده شده:

- SPA تحت مسیر `/panel` روی همان backend Laravel
- Sanctum session cookie + CSRF
- کامپوننت‌ها: Login، Dashboard (فهرست محصولات)، ProductForm (CRUD محصول + variant + media)
- مدیریت خطا با کدهای پایدار و ترجمهٔ فارسی
- تست‌های backend: `OwnerPanelTest` شامل login/logout session، CRUD محصول، دسته‌بندی، فهرست محصولات، پذیرش کامل publish/media، reject publish بدون variant، unauthenticated deny، RBAC deny، tenant isolation، عدم افشای اطلاعات حساس و جریان پذیرش list/view/cancel سفارش

**تست‌های پاس:** ۱۷ تست backend برای پنل مالک، شامل پذیرش کامل، RBAC، tenant isolation، امنیت خطاها و مدیریت سفارش.

#### دستورالعمل اجرایی برای ایجنت کد‌نویس

- فقط روی پنل حداقلی مالک کار کن؛ storefront، cart، checkout، payment، order management و page builder ممنوع‌اند.
- از همان backend Laravel و مسیر داخلی `/panel` استفاده کن؛ subdomain جدا یا CORS پیچیده ممنوع است.
- برای احراز هویت از Sanctum session cookie و CSRF استفاده کن؛ هرگز tenant_id از client ارسال نکن.
- از APIهای موجود Catalog استفاده کن و هرگز API یا schema کاتالوگ را بازطراحی نکن.
- خطاها باید با ساختار پایدار `code`/`errors`/`request_id` ارائه شوند و متن انگلیسیِ raw پیام را برای parsing استفاده نکن.
- برای تست‌ها ابتدا تست‌های جدید یا تغییرشده را اضافه کن، سپس کد را پیاده‌سازی کن.
- پس از تغییر، اجرای focused test، full suite و Pint را لازم دان کن. دستورهای دقیق از پوشهٔ `backend/`:

```powershell
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test --filter=CatalogAcceptanceTest
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\pint --test
```

### CR-004 — مدیریت امن خطا و request ID وجود ندارد — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

`withExceptions` خالی بود و request ID فقط از header کنترل‌نشدهٔ client خوانده می‌شد.

- **اقدام:** middleware تولید UUID سمت سرور (`GenerateRequestId`)، exception handler برای API/HTML، پاسخ production بدون exception/trace و logging ساخت‌یافته/پالایش‌شده اضافه شد.
- **پوشش:** 404، 405، 419، 422، 429، 500، 503 و خطاهای queue؛ هر پاسخ 5xx باید request ID داشته باشد.
- **تست:** production response نباید trace، مسیر فایل، query، secret یا پیام exception را نمایش دهد.

### CR-005 — پیکربندی integrity برای production سخت‌گیرانه نیست — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

`Ed25519IntegritySigner` در نبود key pair، کلید موقت تولید می‌کرد و `verify()` ورودی `key_id` را کنترل نمی‌کرد.

- **ریسک:** امضاها بین processها قابل اعتبارسنجی نیستند؛ key rotation/شناسهٔ کلید قابل اتکا نیست.
- **اقدام:** در production، نبود یا نامعتبر بودن کلید startup را fail می‌کند؛ طول/فرمت key pair (۹۶ بایت) اعتبارسنجی می‌شود و `key_id` از کلید عمومی تولید و با مقدار پیکربندی‌شده تطبیق داده می‌شود. کلید در متغیر محیطی `INTEGRITY_KEY_PAIR` ذخیره می‌شود.
- **تست:** بدون کلید در production fail، key ID نادرست reject، فرمت نامعتبر رد می‌شود، و verify بین instanceهای جدا موفق باشد.

### CR-006 — سطح دسترسی platform admin در model نباید mass-assignable باشد — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

`User::$fillable` شامل `is_platform_admin` بود.

- **ریسک:** در آینده با هر endpoint create/update کاربر، privilege escalation ممکن می‌شود.
- **اقدام:** فیلد از mass assignment حذف شد. حالا فقط seeder/service platform کنترل‌شده با روش صریح می‌تواند آن را تغییر دهد.
- **تست:** `PlatformAdminMassAssignmentTest` تأیید می‌کند که payload کاربر نمی‌تواند platform admin بسازد یا ارتقا دهد.

### CR-007 — مدل‌های append-only بیش از حد باز هستند — **حل‌شده (۲۰۲۶-۰۸-۰۷)**

`ActivityEvent`، `AuditLog` و `IntegritySignature` از `$guarded = []` استفاده می‌کردند.

- **اقدام:** ساخت آن‌ها فقط از serviceهای مشخص انجام می‌شود، فیلدهای قابل نوشتن محدود شده‌اند و ایجاد مستقیم از controller ممنوع/تست شده است.
- **تست:** `AppendOnlyModelsTest` تأیید می‌کند که client نمی‌تواند actor، tenant، previous hash یا signature را کنترل کند.

## P2 — بعد از پایلوت، پیش از مقیاس‌پذیری

### مرحله ۲ — storefront عمومی read-only — **تکمیل و تأییدشده (۲۰۲۶-۰۸-۰۹)**

مرحلهٔ فروشگاه عمومی read-only با موفقیت تکمیل شد. این مرحله محدود و قابل کنترل است:

- فقط read-only public endpoints برای list/detail محصولات و دسته‌ها.
- tenant فقط از Host تعیین می‌شود و هیچ `tenant_id` از client یا request body پذیرفته نمی‌شود.
- draft/archived، variant غیرفعال و media private در پاسخ نمایش داده نمی‌شوند.
- UI سادهٔ mobile-first با Blade + Tailwind برای دسته/محصول و SEO پایه پیاده شده است.
- صفحه‌های عمومی: `/` (فهرست محصولات و دسته‌بندی‌ها)، `/products/{slug}` (جزئیات محصول)، `/categories` (فهرست دسته‌ها).
- SEO پایه: `sitemap.xml` و `robots.txt` اضافه شده‌اند.

#### وضعیت فعلی

- endpointهای عمومی `/api/v1/public/products`, `/api/v1/public/products/{product}` و `/api/v1/public/categories` اضافه شده‌اند.
- StorefrontController با صفحه‌های Blade برای نمایش عمومی پیاده شده است.
- tenant context از middleware `tenant.resolve` و `TenantContext` تأمین می‌شود.
- acceptance tests برای visibility، tenant isolation و صفحات عمومی با موفقیت پاس می‌گذرند (۹ تست جدید).
- اجرای کامل `artisan test` == **۱۹۰ پاس / ۶۲۱ assertion** و `pint --test` سبز است.

#### دستورالعمل اجرایی برای ایجنت کد‌نویس

- از endpoints موجود Catalog استفاده کن و برای سفارش و پرداخت از contractهای جدید استفاده شود.
- برای تغییرات بعدی، ابتدا تست‌های acceptance جدید را اضافه کن، سپس کد را پیاده‌سازی کن.
- پس از تغییر، focused tests، full suite و Pint را اجرا کن.

- RLS PostgreSQL و نقش‌های اتصال جدا.
- checkpoint امضاشده خارج از database عملیاتی و key rotation واقعی.
- diagnostic portal برای توسعه‌دهنده با MFA، IP allowlist، re-authentication، دسترسی زمان‌دار و audit؛ `APP_DEBUG` در production هرگز فعال نشود.
- error tracking خارجی/داخلی با retention، alert و data scrubbing.

## مرحله ۳ — سفارش و پرداخت (P0؛ در حال اجرا)

Fake payment adapter با callback امضاشده (HMAC-SHA256)، idempotency key،
atomicity در transaction و audit trail پیاده شده است:

- Migration برای `orders`, `order_items`, `payments`, `payment_attempts` با tenant isolation و uniqueness idempotency key.
- Enum‌ها: `OrderStatus` (Draft, PendingPayment, Paid, Failed, Cancelled) و `PaymentStatus` (Pending, Succeeded, Failed).
- `FakePaymentService` با `initiate()`, `handleCallback()` و `verify()` — توکن‌های `provider_payment_id` یکتا، replay protection و amount/currency check.
- `CheckoutController`: guest checkout با `Idempotency-Key` header، قیمت فقط از DB، stock decrement در `DB::transaction`، `PaymentServiceInterface::initiate()` درون transaction.
- `PaymentCallbackController`: HMAC-SHA256 signature verification، ۴۰۳ برای امضای نامعتبر یا مقدار تغییر یافته.
- `ShippingService`: نرخ ثابت ۲۰ هزار تومان (قابل پیکربندی).
- ۱۰ تست جدید در `CheckoutOrderPaymentTest`: create order + stock reservation + payment, idempotency, missing key, insufficient stock, inactive variant, cross-tenant variant, callback success, callback replay, tampered amount, invalid signature.

مدیریت سفارش سمت فروشگاه نیز آماده شده است:

- `OrderService::cancel()`: لغو اتمیک سفارش‌های PendingPayment با بازگشت موجودی، تبدیل payment Pending به Failed و ثبت audit `order.cancelled` + `stock.increased` بدون دادهٔ حساس؛ لغو سفارش Paid → 422.
- `OrderService::expirePending()`: انقضای زمان‌دار سفارش‌های pending با پاک‌سازی موجودی per-tenant.
- `OrderController` (store): `GET /api/v1/store/orders` (با فیلتر `status`)، `GET /orders/{order}` و `POST /orders/{order}/cancel` با RBAC `tenant.role:owner,manager,order_operator` و ۴۰۴ بین‌تنسنت.
- `OrderStatus::canTransitionTo()` state machine و `SerializesOrders` trait مشترک (شامل `cancelled_at`/`paid_at`).
- ۱۲ تست جدید در `OrderManagementTest`: لیست/جزئیات با RBAC، cancel و بازگشت موجودی، audit بدون PII، امتناع لغو سفارش paid، ۴۰۴ بین‌تنسنت، انقضای pending و عدم انقضای تازه.

اعلان‌های تراکنشی (بند ۶ مرحلهٔ ۳) پیاده شده‌اند:

- `TransactionalNotifier` و `SendTransactionalNotification` (job با `tries=5` و `backoff=[5,15,30]`، tenant context از `TenantContext`، وضعیت‌های pending/sent/failed با retry).
- ردیف `outbound_notifications` در همان transaction تغییر وضعیت/پرداخت نوشته می‌شود و dispatch بعد از commit انجام می‌شود؛ شکست provider یا صف هرگز پرداخت را fail نمی‌کند.
- پنل مالک با `OrdersView`/`OrderDetailView` سفارش‌ها را فهرست/نمایش می‌دهد و دکمهٔ لغو فقط در وضعیت `pending_payment` دارد؛ جریان پذیرش list/view/cancel به `OwnerPanelTest` اضافه شده است.
- ۵ تست جدید در `OrderNotificationTest`: ثبت هنگام پرداخت/لغو، وضعیت sent پس از اجرای موفق، عدم fail پرداخت هنگام شکست اعلان و replay بی‌اثر.
- اجرای کامل `artisan test` == **۱۹۰ پاس / ۶۲۱ assertion** و `pint --test` سبز.

## روش تحویل

هر CR در PR جدا یا در PR ماژول وابسته، با reference این شناسه، testهای لازم و به‌روزرسانی `22-mvp-handoff.md` تحویل شود. حل یک مورد فقط پس از سبزشدن کل suite و `pint --test` کامل است.
