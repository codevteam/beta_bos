# قابلیت‌های آینده و قواعد تصمیم

## کاربرد

این فایل محل ایده‌ها و تصمیم‌هایی است که هنوز وارد مسیر اجرایی نشده‌اند. ثبت ایده مجوز پیاده‌سازی نیست.

## قواعد انتقال

هر مورد باید این اطلاعات را داشته باشد:

- مسئله و ارزش.
- دلیل خارج‌بودن از فاز فعلی.
- محرک بازبینی.
- وابستگی و ریسک.
- مالک بررسی.
- تاریخ ثبت.

فقط پس از شواهد مشتری، الزام امنیتی/حقوقی یا تصمیم محصول، مورد به roadmap منتقل می‌شود.

## پارکینگ فعلی

| مورد | دلیل تعویق | محرک بازبینی |
|---|---|---|
| قابلیت جدید خارج از پایلوت | فاز ۹ روی QA، deploy و آمادگی production تمرکز دارد | پایان T-523 و sign-off پایلوت |
| RLS و جداسازی database | scope و ریسک بالا؛ isolation فعلی باید proof داشته باشد | رشد tenant یا افزایش دسترسی پشتیبانی |
| ledger کامل مالی و موجودی | order و commerce هنوز باید پایدار شوند | نیاز به reconciliation یا برگشت پیچیده |
| دسترسی تشخیصی امن | ابتدا log و request ID لازم است | رخداد تکرارشونده در production |
| AI content | ارزش هسته commerce هنوز اثبات نشده است | تقاضای واقعی و رضایت داده |
| plugin SDK و webhook گسترده | قرارداد API باید پایدار شود | نیاز integration و ظرفیت پشتیبانی |
| marketplace | رضایت و opt-in لازم دارد | پایلوت موفق و consent روشن |
| CRM، loyalty و wallet | بعد از اثبات commerce | retention و تقاضای مشتری |
| F-001 اتصال logging و alert عملیاتی | provider، sink و owner هنوز انتخاب نشده‌اند | پیش از pilot sign-off و پس از تعیین سرویس |
| F-002 reconciliation commerce | refund، settlement، fee، inventory و chargeback باید با دادهٔ واقعی سنجیده شوند | پس از pilot و payment provider |
| F-003 accounting discovery | chart of accounts، double-entry ledger و قوانین مالی نیازمند تصمیم کسب‌وکار هستند | پس از تثبیت commerce |
| دامنه و branding | نام، دامنهٔ اصلی و wildcard هنوز انتخاب نشده است | تصمیم مالک محصول |
| درگاه پرداخت | کشور، ارز، provider و sandbox هنوز مشخص نیست | تصمیم مالک محصول |
| SMS، email و push | provider و credential boundary هنوز provision نشده است | تصمیم مالک محصول و عملیات |

## D-004 — حالت توسعه و رفع نقص

- وضعیت: پذیرفته‌شده
- تاریخ: ۲۰۲۶-۰۹-۰۳
- تصمیم: تا اعلام صریح مالک، پروژه فقط در محیط توسعه کار می‌کند. هیچ deploy، pilot عملیاتی، domain واقعی، provider خارجی یا owner sign-off انجام نمی‌شود.
- تصمیم: `store1.test` و catalog ساختگی برای regression استفاده می‌شوند. tenant دوم ساختگی فقط برای آزمون isolation لازم است.
- تصمیم: `FakePaymentService` sandbox داخلی است. واحد canonical مبلغ integer `IRR` باقی می‌ماند. تومان فقط یک تصمیم presentation آینده است و در مدل یا قرارداد payment تغییر ایجاد نمی‌کند.
- دلیل: محصول هنوز در مرحلهٔ توسعه و رفع نقص است. تصمیم‌های production در این مرحله ارزش آزمون‌پذیر ندارند.
- اثر: T-522-D و T-523 پارک‌شده می‌مانند. Theme SDK و دامنهٔ اختصاصی واقعی همچنان خارج از دامنهٔ مرحلهٔ فعلی هستند.

## D-005 — Gateway اجباری برای تمام ترافیک فروشگاه

- وضعیت: پذیرفته‌شده
- تاریخ: ۲۰۲۶-۰۹-۰۵
- تصمیم: Beta BOS gateway هر فروشگاه را مدیریت و deploy می‌کند. Browser مشتری و مالک فقط با gateway همان فروشگاه ارتباط دارد.
- تصمیم: Core API فقط درخواست امضاشده با credential server-side gateway را می‌پذیرد. Core درخواست مستقیم browser را برای catalog عمومی و مسیرهای مدیریت رد می‌کند.
- تصمیم: Core tenant را از credential gateway تعیین می‌کند. Host ثبت‌شده فقط binding ثانویه است و tenant را به‌تنهایی تعیین نمی‌کند.
- دلیل: Host و headerهای ارسال‌شده از browser قابل اعتماد نیستند. credential در browser نیز افشاشدنی است.
- اثر: مسیرهای public catalog، customer و store-admin باید به‌صورت مرحله‌ای به gateway authenticated منتقل شوند. secret gateway در runtime secret نگه‌داری می‌شود. تغییر مستقیم frontend برای افزودن API key ممنوع است.

## F-004 — پیگیری پس از سفارش و مرجوعی

- وضعیت: پارک‌شده
- نوع: محصول | عملیات
- مسئله و ارزش: مشتری و فروشگاه به وضعیت‌های قابل‌پیگیری پس از ثبت سفارش، درخواست مرجوعی، بررسی، تأیید یا رد، دریافت کالا و اثر مالی نیاز دارند.
- چرا اکنون نه: جریان اصلی سفارش، پرداخت و gateway trust boundary باید ابتدا کامل و پایدار شوند. سیاست حقوقی، هزینهٔ ارسال، روش refund و مسئول عملیات هنوز تصمیم‌گیری نشده‌اند.
- محرک بازبینی: پایان T-527 و تأیید policy مرجوعی، provider پرداخت و owner عملیات.
- وابستگی و ریسک: مدل state machine سفارش، payment/refund reconciliation، audit immutable، tenant isolation، SLA پشتیبانی، inventory بازگشتی و اطلاع‌رسانی؛ هیچ تغییر وضعیت یا refund نباید بدون idempotency و authorization انجام شود.
- سناریوهای اولیه برای بررسی آینده: مشاهدهٔ timeline سفارش، درخواست مرجوعی کامل یا جزئی، محدودیت زمانی، دلیل و مدرک، تصمیم فروشگاه، دریافت مرسوله، refund کامل یا جزئی، لغو/بستن درخواست و dispute قابل audit.
- مالک بررسی: Product Owner و Developer
- تاریخ: ۲۰۲۶-۰۹-۲۲

## F-005 — قیمت‌گذاری پویا در کنار قیمت ثابت

- وضعیت: پارک‌شده
- نوع: محصول | معماری
- مسئله و ارزش: محصول باید قیمت پایهٔ ثابت را حفظ کند و در آینده بتواند قیمت نهایی را از قواعد کنترل‌شده بر اساس ویژگی‌های کالا، روش پرداخت، محل سفارش یا عوامل مصوب دیگر محاسبه کند.
- چرا اکنون نه: قرارداد فعلی قیمت و snapshot سفارش باید پایدار بماند؛ عوامل، اولویت قواعد، مبنای حقوقی و سیاست نمایش قیمت هنوز مشخص نیستند.
- محرک بازبینی: تصمیم محصول دربارهٔ عوامل قیمت‌گذاری، دامنهٔ جغرافیایی، provider پرداخت و سیاست قیمت نهایی.
- وابستگی و ریسک: order price snapshot، currency/rounding، مالیات، audit rule version، cache invalidation، جلوگیری از تبعیض ناخواسته، سازگاری با payment amount validation و tenant isolation.
- سناریوهای اولیه برای بررسی آینده: قیمت ثابت به‌عنوان fallback، adjustment برای option/ویژگی کالا، payment method، location/zone و ruleهای زمان‌مند؛ توضیح قیمت برای مشتری و ثبت نسخهٔ rule مؤثر در order.
- مالک بررسی: Product Owner، Finance و Developer
- تاریخ: ۲۰۲۶-۰۹-۲۲

## F-006 — کد تخفیف و promotion

- وضعیت: پارک‌شده
- نوع: محصول | commerce
- مسئله و ارزش: فروشگاه به lifecycle کامل promotion نیاز دارد: ساخت، اعتبارسنجی، اعمال، محدودیت استفاده، گزارش‌گیری و لغو امن.
- چرا اکنون نه: checkout و payment فعلی باید پس از T-527 بدون regression تثبیت شوند؛ سیاست مالیاتی، stacking، budget و مسئول تأیید تخفیف مشخص نشده‌اند.
- محرک بازبینی: تصمیم محصول دربارهٔ policy تخفیف، budget، هم‌پوشانی promotion و reporting مالی.
- وابستگی و ریسک: price snapshot، idempotency checkout، stock safety، order/payment amount validation، RBAC، tenant isolation، rate limiting و audit؛ کد یا جزئیات promotion tenant دیگر نباید افشا شود.
- سناریوهای اولیه برای بررسی آینده: درصدی یا مبلغ ثابت، حداقل سبد، محصول/category مشخص، مشتری یا گروه مشتری، اولین خرید، بازهٔ زمانی، سقف مصرف کل/هر مشتری، one-time code، auto-apply promotion، stackable یا exclusive، revoke پس از صدور، refund/partial refund و abuse prevention.
- مالک بررسی: Product Owner، Finance و Developer
- تاریخ: ۲۰۲۶-۰۹-۲۲

## قالب ثبت

```md
## F-XXX — عنوان

- وضعیت: پارک‌شده | نیازمند پژوهش | آماده تصمیم | ردشده
- نوع: محصول | معماری | امنیت | عملیات | حقوقی
- مسئله و ارزش:
- چرا اکنون نه:
- محرک بازبینی:
- وابستگی و ریسک:
- مالک بررسی:
- تاریخ:
```
