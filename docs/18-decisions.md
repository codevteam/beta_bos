# ثبت تصمیم‌ها

## 2026-07-30 — تمرکز بازار اولیه

**تصمیم:** کالاهای فیزیکی و فروشگاه‌های کوچک شبکه‌های اجتماعی در ایران.

**دلیل:** مسئله فوری، امکان عرضه سریع و مسیر روشن برای توسعه Commerce Core.

## 2026-07-30 — مدل مالکیت داده

**تصمیم:** فروشگاه مالک داده و محتوا است؛ پلتفرم مالک نرم‌افزار و زیرساخت است. فایلها و تصاویر و ویدئوهای هر فروشگاه در سمت ui خود فروشگاه ذخیره شود

**دلیل:** اعتماد، کاهش ریسک حقوقی و امکان خروج داده.

## 2026-07-30 — مدل عرضه

**تصمیم:** ابتدا راه‌اندازی و فروشگاه‌سازی مدیریت‌شده، سپس self-service انتخابی.

**دلیل:** یادگیری سریع از مشتری و کنترل هزینه پشتیبانی.

## 2026-07-30 — معماری اولیه

**تصمیم:** modular monolith چندمستاجری برای MVP.

**دلیل:** سرعت عرضه و کاهش پیچیدگی؛ با امکان جداسازی تدریجی در آینده.

## 2026-07-30 — Marketplace

**تصمیم:** خارج از MVP و فقط با رضایت صریح فروشگاه‌ها.

**دلیل:** تمرکز بر ارزش اصلی و حفظ اعتماد داده.

## 2026-07-30 — پشته فنی گام پایه

**تصمیم:** Laravel 12 روی PHP 8.4، PostgreSQL 16 و Redis 7 برای MVP؛ Vue 3 + TypeScript برای پنل. ذخیره‌سازی رسانه با قرارداد S3-compatible و قابل میزبانی در ایران انجام می‌شود.

**دلیل:** با مهارت‌های تیم هم‌راستاست، برای یک modular monolith امن و سریع مناسب است و ما را به سرویس‌های تحریم‌شده وابسته نمی‌کند.

**اصلاح ۲۰۲۶-۰۸-۰۳:** نسخهٔ PHP از ۸.۳ به **۸.۴.۲۴** ارتقا یافت (نسخهٔ نصب‌شده روی میزبان توسعه). Enum‌ها، readonly property‌ها و کاست‌های enum به‌طور فعال استفاده می‌شوند.

## 2026-07-30 — هویت و دامنه اولیه

**تصمیم:** ایمیل/رمزعبور و OTP موبایل هر دو پشتیبانی می‌شوند؛ ارسال از طریق adapterهای قابل‌پیکربندی برای provider کسب‌وکار یا provider پیش‌فرض پلتفرم انجام می‌شود. هر فروشگاه یک زیردامنه رایگان و امکان دامنه اختصاصیِ تأییدشده دارد.

**دلیل:** شروع سریع فروشگاه و امکان انطباق با عملیات و هویت مستقل هر کسب‌وکار.

## 2026-07-30 — یکپارچگی داده و آمادگی مالی/انبار

**تصمیم:** داده‌ها و فایل‌های حساس با digest SHA-256 و امضای Ed25519 نسخه‌دار می‌شوند. رویدادهای حساس و فعالیت‌ها append-only و hash-chained هستند و checkpointهای روزانه خارج از دیتابیس عملیاتی نگهداری می‌شوند. حسابداری و موجودی به‌ترتیب با دفترکل دوطرفه و ledger موجودی طراحی می‌شوند.

**دلیل:** قابلیت حسابرسی، کشف دست‌کاری و پایه درست برای پرداخت، فاکتور، تسویه و کنترل موجودی، بدون ادعای امضای حقوقی اشخاص در MVP.

---

## ۲۰۲۶-۰۸-۰۳ — تصمیمات اجرایی گام پایه

هشت تصمیم زیر در جریان پیاده‌سازی گام ۱ ثبت شدند تا ابهام‌های طراحی `docs/19-foundation-design.md` را مشخص کنند. هرکدام در کد موجود است و در `19-foundation-design.md` با علامت ✅ مشخص شده‌اند.

### D-008 — حل tenant صرفاً از Host header

**تصمیم:** شناسهٔ tenant **فقط** از Host header درخواست با `ResolveTenantFromHost` استخراج می‌شود و در `TenantContext` (singleton با request scope) قرار می‌گیرد. هرگز از body، query string یا route parameter پذیرفته نمی‌شود.

**دلیل:** جلوگیری از جعل tenant (`tenant_id` spoofing) و یک منبع حقیقت واحد. Platform Admin روی `admin.<base-domain>` بدون tenant context فعالیت می‌کند.

### D-009 — Redis client: predis روی میزبان، phpredis در Docker

**تصمیم:** برای اجرای تست‌ها و artisan روی میزبان PHP ویندوزی، از **predis** استفاده می‌شود (`REDIS_CLIENT=predis` در `.env`). در Docker از phpredis استفاده می‌شود.

**دلیل:** phpredis نیاز به کامپایل افزونهٔ C دارد که روی میزبان توسعه موجود نبود. predis یک replacement خالص-PHP است و تکالیف rate limit و cache را پوشش می‌دهد.

### D-010 — فایل `php.ini` محلی پروژه

**تصمیم:** یک کپی `php.ini` در `.php/php.ini` نگهداری می‌شود که افزونه‌های fileinfo، curl، sodium، gd، exif و intl را فعال می‌کند. تمام دستورات PHP با `-c .php/php.ini` اجرا می‌شوند.

**دلیل:** نصب پیش‌فرض PHP روی میزبان این افزونه‌ها را غیرفعال داشت. قراردادن ini در پروژه، محیط توسعه را برای همهٔ اعضای تیم یکنواخت می‌کند.

### D-011 — رفتار `BelongsToTenant` در برابر factory

**تصمیم:** trait `BelongsToTenant` یک global scope اضافه می‌کند که بدون tenant context عبارت `WHERE 1 = 0` می‌سازد (نه خطا). در رویداد `creating`، اگر `tenant_id` از قبل تنظیم شده باشد، آن را می‌پذیرد؛ در غیر این صورت از `TenantContext` می‌گیرد و اگر context خالی باشد، `LogicException` پرتاب می‌شود.

**دلیل:** global scope باید در controller‌ها (که context دارند) و factory‌ها (که `tenant_id` را مستقیم تنظیم می‌کنند) به‌طور یکسان کار کند. یک test helper نمی‌تواند HTTP request شبیه‌سازی کند فقط برای context.

### D-012 — `tenant_id` برای Store و Domain از `$fillable` حذف شد

**تصمیم:** در `Store` و `Domain`، `tenant_id` در `$fillable` **نیست**. فقط از طریق `TenantContext` (در controller‌ها) یا `forceCreate`/دستور مستقیم (در factory‌ها) تنظیم می‌شود.

**دلیل:** جلوگیری از mass-assignment spoofing. `TenantMembership` چون به‌وسیلهٔ Owner دعوت می‌شود و tenant از context می‌آید، همچنان `tenant_id` را در `$fillable` نگه داشته (با تضمین اینکه controller هرگز آن را از body نمی‌گیرد).

### D-013 — تفکیک middleware به چهار لایه

**تصمیم:** چهار middleware جداگانه تعریف شد:

- `tenant.resolve` (`ResolveTenantFromHost`) — host → tenant
- `platform.admin` (`RequirePlatformAdmin`) — فقط روی `admin.<base-domain>`
- `tenant.member` (`RequireTenantMembership`) — عضویت فعال الزامی
- `tenant.role:owner,manager` (`RequireTenantMembership` پارامتریک) — نقش خاص

اولویت middleware طوری تنظیم شد که `tenant.resolve` و `tenant.member` **قبل از** `SubstituteBindings` (route-model binding) اجرا شوند، وگرنه binding بدون context tenant انجام می‌شد و همیشه ۴۰۴ می‌داد.

**دلیل:** جداسازی مسئولیت‌ها و اطمینان از tenant context پیش از هر resolution.

### D-014 — مدل دعوت عضو با placeholder user

**تصمیم:** هنگام دعوت کاربری که اکانت ندارد، یک `User` placeholder با رمز تصادفی ۳۲ کاراکتری ساخته می‌شود و `TenantMembership` با وضعیت `pending` به آن متصل می‌شود. کاربر با لینک دعوت فعال می‌شود.

**دلیل:** `user_id` در `tenant_memberships` `NOT NULL` است. ایجاد membership بدون user، محدودیت پایگاه داده را نقض می‌کرد.

### D-015 — قرارداد `AuditLogger`

**تصمیم:** یک سرویس `AuditLogger` با متد `log(event, subjectType, subjectId, before, after, request)` پیاده‌سازی شد که:

- `tenant_id` را از `TenantContext` می‌گیرد (nullable برای رویدادهای platform)
- `actor_id`، `ip` و `request_id` را از request استخراج می‌کند

**وضعیت اجرایی:** قرارداد redaction پابرجاست، اما پیاده‌سازی فعلی هنوز payload را پالایش نمی‌کند. تکمیل آن با `CR-001` پیش از APIهای کاتالوگ الزامی است.

**دلیل:** یک API واحد برای audit، تا controller‌ها به‌طور یکسان ثبت کنند و redaction در یک نقطه متمرکز باشد.

### D-016 — استراتژی بومی‌سازی و قالب خطا

**تصمیم:** تفکیک نقش ترجمه: backend فقط `code`/`field`/`params` پایدار تولید می‌کند و هرگز متن localized. frontend از فایل‌های زبان خود ترجمه می‌کند. قالب یکپارچهٔ خطا `{ code, message?, request_id, details?, errors? }` است؛ `message` فقط برای محیط کسب‌وکار (انگلیسی) و برای storefront `null` است. تشخیص Admin از Storefront با HTTP header استاندارد `Accept-Language` انجام می‌شود (`en` → انگلیسی، غیرآن → storefront).

**دلیل:** قرارداد API پایدار، افزودن زبان بدون تغییر backend، پشتیبانی از کلاینت‌های متعدد (وب/موبایل) با یک API. جزئیات در `docs/21-localization.md`.

---

## ۲۰۲۶-۰۸-۰۵ — رفع خط مبنا (مرحلهٔ ۰ handoff)

چهار تصمیم زیر برای پایدارسازی خط مبنا (۹ شکست → ۰ شکست) و همسوسازی قراردادها با کد ثبت شدند.

### D-017 — انتقال `php.ini` پروژه به زیرپروسهٔ `artisan test`

**تصمیم:** یک `App\Console\Commands\TestCommand` سفارشی از `NunoMaduro\Collision\Adapters\Laravel\Commands\TestCommand` ارث می‌برد و تنها متد `binary()` را override می‌کند تا فلگ `-c <repo-root>/.php/php.ini` بلافاصله پس از `PHP_BINARY` به آرایهٔ دستور تزریق شود. این command در `bootstrap/app.php` با `withCommands([...])` صریحاً ثبت شده تا بر command package-discovered غلبه کند.

**دلیل:** `artisan test` یک زیرپروسهٔ PHPUnit جدا با `[PHP_BINARY, 'vendor/phpunit/phpunit/phpunit']` می‌سازد و فلگ `-c` که parent با آن اجرا شده را منتقل نمی‌کند. نتیجه، اجرای زیرپروسه با ini پیش‌فرض میزبان (بدون sodium) و شکست ۶ تست امضای Ed25519 با `Call to undefined function sodium_crypto_sign_keypair()` بود. این رفع، قرارداد D-010 را در سطح application تضمین می‌کند.

### D-018 — اعمال اولویت middleware در `bootstrap/app.php`

**تصمیم:** با `$middleware->prependToPriorityList(SubstituteBindings::class, ResolveTenantFromHost::class)` و همین‌طور برای `RequireTenantMembership`، اجرای این دو middleware را **قبل از** `SubstituteBindings` (route-model binding) تضمین می‌کنیم.

**دلیل:** بدون این تنظیم، binding مدل‌های tenant-owned با `TenantContext` خالی انجام می‌شد، global scopeٔ `BelongsToTenant` به `WHERE 1 = 0` فرومی‌پاشید و هر route دارای binding (`/domains/{domain}`، `/members/{membership}`) به‌جای پاسخ موردنظر (۴۰۳/۴۲۲) با ۴۰۴ برمی‌گشت. سند `19-foundation-design.md` (§اولویت middleware) این را توصیف کرده بود ولی کد عقب بود؛ اکنون همسو شد (D-013 عملیاتی شد).

### D-019 — قرارداد تأیید خودکار دامنه: فقط زیردامنهٔ canonical

**تصمیم:** در MVP، **فقط** زیردامنهٔ canonical هر tenant یعنی `<slug>.<PLATFORM_BASE_DOMAIN>` به‌طور خودکار تأیید می‌شود و `status = active` می‌گیرد. هر زیردامنهٔ دیگر یا هر دامنهٔ اختصاصی به‌صورت `pending_verification` با `verification_token` ثبت می‌شود و نیاز به تأیید دستی دارد.

**دلیل:** جلوگیری از تصاحب زیردامنه‌های متقلبانه روی دامنهٔ پایه و همسوسازی تست با قرارداد امن. پیاده‌سازی در `DomainController::store` از قبل این رفتار را داشت؛ تنها تست (`test_subdomain_auto_verifies`) که انتظار تأیید خودکار زیردامنهٔ غیر-canonical را داشت، به دو تست همسو با قرارداد (`test_canonical_subdomain_auto_verifies` و `test_custom_domain_requires_verification`) تبدیل شد.

### D-020 — سیاست یکنواخت ۴۰۴ برای دسترسی cross-tenant

**تصمیم:** هرگونه دسترسی به منبع tenant-owned متعلق به tenant دیگر (چه route-model binding چه بررسی صریح در controller) به‌جای ۴۰۳، **۴۰۴** برمی‌گرداند تا از افشای وجود منبع جلوگیری شود. این سیاست در `DomainController::update` و `MemberController::update` پیاده است و با global scopeٔ `BelongsToTenant` (که رکورد را اصلاً برنمی‌گرداند) سازگار است.

**دلیل:** پنهان‌سازی وجود منبع نسبت به افشای آن ترجیح دارد و با جداسازی tenant در لایهٔ داده هم‌راستاست. تست `test_update_domain_of_other_tenant_is_denied` به‌جای انتظار ۴۰۳، اکنون ۴۰۴ را با `assertNotFound()` تأیید می‌کند (پس از اعمال D-018 که binding را پیش از دسترسی controller اجرا می‌کند).

### D-021 — Debug production و قرارداد خطای عمومی

**تصمیم:** `APP_DEBUG` در production همیشه `false` می‌ماند و هیچ پنل یا کاربر عادی نباید بتواند آن را تغییر دهد. پاسخ 5xx به کاربر فقط `code` و `request_id` می‌دهد؛ exception، stack trace، مسیر فایل، query و secret هرگز نمایش داده نمی‌شوند. خطاها با request ID سمت سرور و logging ساخت‌یافته/پالایش‌شده ثبت می‌شوند.

**مسیر آینده:** نیاز توسعه‌دهنده با Diagnostic Access جداگانه، محدود و audit‌شده حل می‌شود، نه با فعال‌کردن `APP_DEBUG`. جزئیات و trigger آن در `23-future-considerations.md` ثبت شده است.

**دلیل:** debug page تولیدی هم یک ریسک افشای اطلاعات است و هم مرز دسترسی مشتری/اپراتور با توسعه‌دهنده را مخدوش می‌کند. پیاده‌سازی این تصمیم (`CR-004`) پیش از staging/pilot لازم است.

### D-022 — رابطهٔ رسانهٔ محصول با pivot tenant-scoped

**تصمیم:** در MVP، ارتباط `Product` و `MediaAsset` با جدول افزایشی `product_media`
نگهداری می‌شود. pivot شامل `tenant_id` و `sort_order` است و `ProductMedia` تنها
فیلدهای سیستمی لازم برای اتصال سرویس را می‌پذیرد. API هرگز `storage_key` را
برنمی‌گرداند؛ فقط metadata عمومی و `uuid` برمی‌گردد.

**دلیل:** یک asset می‌تواند با ترتیب نمایش مشخص به محصول متصل شود، درحالی‌که scope
مدل‌های دو طرف و invariant tenant حفظ می‌شود. این تصمیم مالکیت polymorphic ناقص را
برای Catalog MVP جایگزین می‌کند؛ delivery کنترل‌شده هنوز یک گیت جداگانه است.

### D-023 — حذف کاتالوگ در MVP با archive، نه delete endpoint

**تصمیم:** API فعلی Catalog فقط create/read/update دارد و lifecycle محصول/دسته/variant
را با `draft`، `active` و `archived` کنترل می‌کند؛ hard-delete endpoint بخشی از MVP
فعلی نیست. detach رسانه، فقط اتصال محصول را حذف می‌کند و asset بدون اتصال را
`deleted` علامت می‌زند.

**دلیل:** نگهداری trail حسابرسی و جلوگیری از حذف ناخواستهٔ دادهٔ فروشگاه. هر تغییر به
hard delete یا retention باید با تصمیم جدید و سیاست export/delete مرحلهٔ پایلوت همراه باشد.

## ۲۰۲۶-۰۸-۰۸ — تصمیمات جدید پنل مالک و فرانت‌اند

### D-024 — استقرار پنل مالک روی همان backend Laravel

**تصمیم:** پنل مدیریت مالک باید روی همان سرور مرکزی Laravel قرار بگیرد و به صورت
same-origin تحت یک مسیر داخلی مانند `/panel` یا `/admin` ارائه شود.

**دلیل:** این انتخاب پیچیدگی DNS، TLS و CORS را کاهش می‌دهد و با معماری tenant
فعلی که صرفاً از Host resolver استفاده می‌کند سازگارتر است. همچنین مدیریت session
و رابط کاربری پنل کم‌ریسک‌تر می‌شود.

### D-025 — auth پنل مالک با Sanctum session cookie + CSRF

**تصمیم:** برای پنل مالک از `Sanctum` با session cookie و CSRF protection استفاده شود.

**دلیل:** این روش امن‌ترین و سازگارترین راه برای فاز فعلی پنل است. اگر پنل same-origin
باشد، cookie-based auth تجربهٔ بهتری فراهم می‌کند و نیازی به token-based auth
stateless ندارد.

### D-026 — شروع با تست‌های API و frontend unit/feature

**تصمیم:** در این فاز frontend را با backend API tests و Vue unit/feature tests شروع کنیم؛
full browser E2E با Playwright یا Dusk فعلاً ضروری نیست.

**دلیل:** اضافه کردن Chromium و نگهداری E2E کامل در کنار توسعه‌ی سریع پنل، پیچیدگی
بیش از حد ایجاد می‌کند. مسیر کم‌ریسک‌تر این است که ابتدا جریان اصلی پنل را با
contract tests و component/unit tests تثبیت کنیم و سپس در صورت نیاز E2E سبک اضافه کنیم.

### D-027 — `VITE_AUTH_BASE_URL` برای هماهنگی cookie domain

**تصمیم:** در هر دو اپ `store-admin` و `storefront`، `VITE_AUTH_BASE_URL` برابر با
`http://127.0.0.1:8000` تنظیم شده و تمام درخواست‌های auth (login/logout/csrf) و API
از یک دامنه عبور می‌کنند.

**دلیل:** وقتی login از طریق Vite proxy و درخواست‌های بعدی مستقیماً به backend
می‌رفتند، browser cookie session را برای دامنه‌های متفاوت ارسال نمی‌کرد و `/me`
همیشه 401 می‌گرفت. با یک‌سازی origin، cookie به‌درستی ذخیره و ارسال می‌شود.

### D-028 — CSRF handling سفارشی در frontend

**تصمیم:** به جای استفاده از `xsrfCookieName`/`xsrfHeaderName` داخلی Axios،
از response interceptor برای استخراج `XSRF-TOKEN` از `Set-Cookie` و request
interceptor برای ارسال هدر `X-XSRF-TOKEN` در درخواست‌های mutating استفاده می‌شود.

**دلیل:** Axios به‌طور داخلی `document.cookie` را می‌خواند که فقط کوکی‌های دامنه
فعلی را دارد. وقتی API requests به `127.0.0.1:8000` می‌روند، `document.cookie`
در `panel.beta-bos.test:5173` شامل `XSRF-TOKEN` آن origin نیست. این روش، مشکل
را با خواندن مستقیم `Set-Cookie` از response حل می‌کند.
