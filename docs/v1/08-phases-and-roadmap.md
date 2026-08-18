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
| ۵. storefront عمومی | نمایش read-only محصول فعال و SEO پایه | فعال |
| ۶. پنل مالک | ورود، محصول، variant، media و publish | پذیرفته‌شده |
| ۷. onboarding و platform ops | site، recovery، identity کامل، notification و public docs | پذیرفته‌شده |
| ۸. commerce | customer، cart، checkout، order، payment و shipping | پذیرفته‌شده |
| ۹. پایلوت | observability، backup، restore، rollback، TLS و release | بعدی |
| ۱۰. رشد | inventory، analytics، AI، theme SDK، plugin و marketplace | پارک‌شده |

## مسیر فعلی

1. storefront عمومی را با catalog API و visibility کامل کن.
2. پذیرش storefront را با tenant isolation و آزمون‌های read-only ثبت کن.
3. onboarding، identity، notification و public API docs را harden کن.
4. فقط پس از انتخاب درگاه، sandbox و سیاست ارسال، commerce را شروع کن.
5. restore drill، rollback و release readiness را برای پایلوت اثبات کن.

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
3. تسک جدید: نیاز به تعریف در `docs/v1/10-future-and-decisions.md`.

پس از عبور گیت T-513، فاز ۸ commerce فعال شد. کار جاری به T-514
برمی‌گردد و روی پیاده‌سازی customer، cart، checkout، order، payment و shipping تمرکز دارد.

## اصلاح وضعیت پس از T-513 و remediation گیت پرداخت

گیت T-513 با proof واقعی عبور کرد. فاز ۸ commerce فعال است، اما پیش از شروع
پیاده‌سازی، remediation گیت پرداخت (T-513A تا T-513F) کامل شد: retry واقعی،
signed URL موقت اجباری، هندل امن payload نامعتبر، idempotency اتمیک و
هم‌راستاسازی مدل PaymentAttempt با Option A (callback_key قطعی).
`T-514` تا پذیرش T-513E تا T-513I به‌عنوان NEXT باقی می‌ماند.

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
