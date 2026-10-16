# برنامهٔ اجرای پایلوت و وابستگی‌های بیرونی

## کاربرد

این فایل کارهایی را مشخص می‌کند که مالک پروژه باید برای اجرای پایلوت و production انجام دهد.

## وضعیت فعلی

- محصول در توسعه و رفع نقص است. برنامهٔ launch یا پایلوت عملیاتی تأیید نشده است.
- سرور واقعی برای deploy آماده نیست.
- دامنه و برند انتخاب نشده است.
- درگاه پرداخت انتخاب نشده است.
- پنل SMS آماده نیست.
- provider ایمیل و push انتخاب نشده است.
- `.php/php.ini` فقط تغییر محلی توسعه است و نباید commit شود.

Topology توسعه نهایی شده است: shared edge در core، store gateway مستقل برای
`store1.test`، `panel.store1.test` و `media.store1.test`، و API/PostgreSQL/Redis
مرکزی در core. T-522 تا تأیید scope مالک محصول PROPOSED است.

## تصمیم توسعهٔ فعلی — ۲۰۲۶-۰۹-۰۳

- محیط `*.test` فقط محیط توسعه و regression است. این محیط پایلوت یا production نیست.
- `store1.test` فروشگاه نمونهٔ اصلی است. دادهٔ آن ساختگی است.
- تست isolation باید دست‌کم یک tenant دوم ساختگی را در سطح backend پوشش دهد. برای آن gateway یا دامنهٔ runtime جدید ساخته نمی‌شود.
- catalog نمونه شامل پوشاک ساختگی، category، variant، محصول active، محصول draft یا archived و media مجاز است. دادهٔ واقعی مشتری یا فروشگاه وارد repository نمی‌شود.
- `FakePaymentService` با HMAC-SHA256 sandbox داخلی توسعه است. مبلغ canonical فقط integer `IRR` است. پرداخت واقعی، adapter درگاه و تبدیل یا نمایش تومان در این مرحله تغییر نمی‌کند.
- email، SMS و push خارجی provision نمی‌شوند. آزمون‌ها فقط delivery record و fake adapter موجود را بررسی می‌کنند.
- مالک پروژه تنها صاحب sign-off نهایی است. تا اعلام صریح مالک، T-522-D و هر پذیرش پایلوت یا production اجرا نمی‌شود.
- T-523 تا تعیین برنامهٔ launch، target عملیاتی و owner عملیاتی پارک‌شده است. proof محلی جایگزین آن نیست.

## تصمیم‌های موردنیاز مالک

### دامنه و برند

مالک باید نام برند، دامنه اصلی، دامنه API، دامنه admin و الگوی دامنه tenant را اعلام کند. پس از تصمیم، DNS، TLS، CORS، Sanctum و `VITE_APP_HOST` با آن sync می‌شوند.

### درگاه پرداخت

مالک باید کشور، ارز، درگاه ترجیحی، sandbox، callback contract و روش تسویه را اعلام کند. تا آن زمان payment واقعی فعال نمی‌شود و فقط sandbox و fake provider مجاز است.

### SMS

مالک باید provider، کشور ارسال، sender، هزینه، rate limit و webhook status را تعیین کند. secret فقط در secret store قرار می‌گیرد.

### Email و Push

مالک باید برای email، provider، دامنه ارسال، SPF، DKIM، DMARC و آدرس reply-to را آماده کند. برای push باید channel، کلید server، public application ID و سیاست opt-in مشخص شود. credential را در چت یا repository ارسال نکن؛ فقط نام provider و وضعیت تنظیم را اعلام کن.

## کارهای T-522 پس از تأیید scope

- T-522-A: tenant و host binding را برای سه دامنهٔ store1 ثبت و تست کن.
- T-522-B: catalog seed و media bridge tenant را provision و تست کن.
- T-522-C: registration، customer، cart، checkout و order را با provider مصوب اجرا کن.
- T-522-D: acceptance خودکار و closeout مالک را ثبت کن.
- owner و مسیر escalation را ثبت کن.

## کارهای T-523

- target عملیاتی restore را تعیین کن.
- PostgreSQL، Redis و media را restore کن.
- RPO و RTO را اندازه بگیر.
- integrity و tenant isolation را پس از restore بررسی کن.
- owner sign-off ثبت کن.

## سیستم logging و alert

Repository اکنون request ID، log امن و monitoring command دارد. برای عملیات واقعی باید یک log sink مرکزی، retention، alert channel، dashboard و owner escalation انتخاب شود. خطاهای 5xx، queue failure، payment callback failure، backup failure و auth anomaly باید alert بسازند.

## شرط شروع deploy واقعی

Deploy واقعی تا زمان فراهم‌شدن server، DNS/TLS، secret store، registry، deploy adapter، backup storage و alert channel انجام نمی‌شود.
