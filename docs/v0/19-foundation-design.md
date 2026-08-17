# طراحی گام ۱: پایه پلتفرم

> **وضعیت:** پایهٔ پلتفرم تکمیل و در ۲۰۲۶-۰۸-۰۵ با ۴۹ تست/۱۲۲ assertion و Pint سبز تأیید شد. فعالیت‌های پیشرفتهٔ باقی‌مانده عمداً به بعد از مسیر بحرانی MVP منتقل شده‌اند. وضعیت اجرای فعلی در `22-mvp-handoff.md` منبع اصلی است.

## تصمیم اجرایی

برای MVP یک **modular monolith API-first** پیاده‌سازی می‌شود:

- Backend: Laravel 12 روی **PHP 8.4.24** ✅، با ماژول‌های `Identity`، `Tenancy`، `StoreSettings`، `Domains` و `Audit`.
- پنل: Vue 3 + TypeScript + Vite؛ در این گام فقط قرارداد و پوسته ورود/مدیریت فروشگاه را مصرف می‌کند. ⏳
- داده اصلی: PostgreSQL 16 ✅. Redis 7 برای rate limit، cache و صف‌های کوتاه‌مدت ✅ (با predis روی میزبان، phpredis در Docker — D-009).
- ذخیره‌سازی فایل: سازگار با S3 و قابل میزبانی در ایران (MinIO یا Object Storage ارائه‌دهنده داخلی). در این گام فقط قرارداد storage تعریف می‌شود. ⏳
- استقرار: کانتینری روی VPS یا cloud داخلی؛ reverse proxy مسئول TLS است. هیچ وابستگی ضروری به Google، AWS، Azure یا سرویس تحریم‌شده نداریم.

> محیط توسعه/CI باید PHP 8.4 و PostgreSQL 16 داشته باشد. افزونه‌های fileinfo، curl، sodium، gd، exif و intl الزامی‌اند؛ فایل `.php/php.ini` پروژه این افزونه‌ها را فعال می‌کند (D-010).

## محدوده این گام

### داخل محدوده

- ✅ ایجاد و مدیریت کنترل‌شده فروشگاه توسط Platform Admin (`POST /api/v1/platform/tenants`).
- ✅ حساب کاربری، عضویت در فروشگاه و نقش‌های `Platform Admin`، `Tenant Owner`، `Store Manager`، `Order Operator` و `Content Editor`.
- ✅ ورود با ایمیل/رمزعبور و ورود/تأیید با کد یک‌بارمصرف موبایل؛ هر دو از ابتدا در مدل داده پشتیبانی می‌شوند.
- ✅ تعیین فروشگاه از دامنه، زیردامنه رایگان و دامنه اختصاصیِ تأییدشده (`ResolveTenantFromHost`).
- ✅ تنظیمات پایه فروشگاه، ثبت رخدادهای حساس و پایش حداقلی (`AuditLogger`).
- ✅ tenant isolation در لایه درخواست، مجوز و داده (`BelongsToTenant` + global scope + middleware).
- ✅ زیرساخت رویدادهای کسب‌وکار و مشتری (`activity_events`)، hash-chain و Ed25519 integrity signer پایه.
- ⏳ قراردادهای دفترکل مالی و موجودی؛ پیاده‌سازی جریان‌های عملیاتی آن‌ها در گام‌های سفارش و کاتالوگ انجام می‌شود.

### خارج از محدوده

- ثبت‌نام self-service، پرداخت، محصول، پیام تراکنشی سفارش و پنل کامل عملیات.
- ارسال واقعی پیامک/ایمیل از نخستین commit؛ ابتدا adapter و پیکربندی رمزنگاری‌شده آماده می‌شود. اتصال به ارائه‌دهنده پس از انتخاب کسب‌وکار آزمایشی انجام می‌شود.
- صدور خودکار گواهی TLS و اتصال DNS خودکار؛ اما وضعیت و فرایند تأیید دامنه آماده خواهد بود.

## مدل داده پیشنهادی

| موجودیت | فیلدهای اصلی | مالک داده |
|---|---|---|
| `tenants` | `id`, `slug`, `status`, `name`, `created_at` | پلتفرم/فروشگاه |
| `stores` | `id`, `tenant_id`, `name`, `legal_name`, `status`, `timezone`, `locale` | tenant |
| `domains` | `id`, `tenant_id`, `host`, `type`, `is_primary`, `verification_token`, `verified_at`, `status` | tenant |
| `users` | `id`, `email`, `mobile`, `password`, `status`, `email_verified_at`, `mobile_verified_at` | پلتفرم |
| `tenant_memberships` | `id`, `tenant_id`, `user_id`, `role`, `status`, `invited_by` | tenant |
| `store_settings` | `tenant_id`, `key`, `value_json`, `updated_by` | tenant |
| `notification_channels` | `id`, `tenant_id`, `channel`, `provider`, `encrypted_config`, `status` | tenant |
| `otp_challenges` | `id`, `user_id?`, `mobile`, `purpose`, `code_hash`, `expires_at`, `consumed_at`, `attempts` | Identity |
| `audit_logs` | `id`, `tenant_id?`, `actor_id?`, `event`, `subject_type`, `subject_id`, `before_json`, `after_json`, `ip`, `request_id` | پلتفرم |
| `activity_events` | `id`, `tenant_id`, `actor_type`, `actor_id?`, `customer_id?`, `name`, `occurred_at`, `metadata_json`, `request_id` | tenant |
| `integrity_signatures` | `id`, `tenant_id?`, `subject_type`, `subject_id`, `version`, `digest`, `algorithm`, `key_id`, `signature`, `signed_at` | پلتفرم |
| `file_assets` | `id`, `tenant_id`, `storage_key`, `original_name`, `mime_type`, `byte_size`, `sha256`, `signature_id`, `status` | tenant |

تمام جدول‌های متعلق به فروشگاه، `tenant_id NOT NULL` دارند. شناسه tenant فقط از resolver دامنه یا عضویتِ توکن احراز هویت ساخته می‌شود و از body، query string یا route parameter پذیرفته نمی‌شود.

برای ماژول‌های بعدی، دو دفترکل append-only از ابتدا قرارداد دارند:

- `financial_journal_entries` و `financial_journal_lines`: ثبت دوطرفه مبلغ‌های سفارش، پرداخت، برگشت، تخفیف، هزینه ارسال و تسویه. هر سند حداقل دو سطر متوازن دارد، مبلغ‌ها integer (ریال) هستند و سند posted قابل ویرایش/حذف نیست؛ اصلاح فقط با سند معکوس انجام می‌شود.
- `inventory_ledger_entries`: دریافت، رزرو، آزادسازی، فروش، برگشت و تعدیل موجودی برای `sku` و محل نگهداری. موجودی قابل‌استفاده از مجموع ledger محاسبه می‌شود، نه از شمارنده قابل‌ویرایش. MVP یک محل نگهداری پیش‌فرض دارد؛ چندانباره خارج از محدوده است.

## جریان درخواست و مجوز

1. Reverse proxy فقط hostهای مورداعتماد را به برنامه می‌رساند؛ برنامه به `X-Forwarded-Host` غیرقابل‌اعتماد اتکا نمی‌کند.
2. ✅ `ResolveTenantFromHost` دامنه فعال را به tenant تبدیل می‌کند و در `TenantContext` (singleton با request scope) قرار می‌دهد. مسیرهای platform از hostname جداگانه (`admin.<base-domain>`) استفاده می‌کنند و tenant context خالی دارند.
3. ✅ `Authenticate` کاربر را از Sanctum token شناسایی می‌کند.
4. ✅ `RequireTenantMembership` عضویت فعال کاربر در tenant حل‌شده را بررسی می‌کند و `currentMembership` را در request attribute قرار می‌دهد. این middleware پارامتریک است (`tenant.role:owner,manager`) و نقش‌ها را از نام کوتاه به enum نگاشت می‌کند (D-013). Platform Admin فقط روی مسیرهای platform مجاز است؛ دسترسی پشتیبانی به داده tenant بعداً باید صریح، موقت و audit‌شده باشد.
5. ✅ شناسهٔ tenant **فقط** از `TenantContext` می‌آید، نه از body، query یا route (D-008).
6. ✅ مدل‌ها با `BelongsToTenant` و global scope محدود می‌شوند (D-011): بدون context، کوئری `WHERE 1 = 0` برمی‌گرداند و `creating` در نبود context یا `tenant_id` از قبل تنظیم‌شده، `LogicException` پرتاب می‌کند.
7. ⏳ در PostgreSQL، RLS به عنوان دفاع دوم برای جدول‌های tenant-owned فعال می‌شود؛ اتصال‌های کاربردی tenant context را با `SET LOCAL` می‌گیرند و وظایف platform از اتصال محدود و جدا استفاده می‌کنند.

> **اولویت middleware:** `ResolveTenantFromHost` و `RequireTenantMembership` باید **قبل از** `SubstituteBindings` (route-model binding) اجرا شوند، وگرنه binding بدون tenant context انجام می‌شد و همیشه ۴۰۴ می‌داد. این اولویت در `bootstrap/app.php` با متد `prependToPriorityList` تنظیم شده است.

## احراز هویت و ارسال کد

- ورود رمزعبور: ایمیل یکتا، password hash با Argon2id، محدودسازی نرخ، reset-token یک‌بارمصرف.
- OTP موبایل: کد ۶ رقمی هش‌شده، عمر ۵ دقیقه، سقف تلاش و cooldown؛ پاسخ API هرگز وجود داشتن شماره را افشا نمی‌کند.
- کانال ارسال adapter-based است: `EmailProvider` و `SmsProvider`. تنظیمات هر کسب‌وکار با رمزنگاری application-level ذخیره و فقط برای tenant مالک قابل ویرایش است. پلتفرم می‌تواند provider پیش‌فرض داشته باشد.
- credentials و payload حساس هرگز در log یا audit ثبت نمی‌شوند. تغییر provider یا sender یک رویداد حساس audit است.

## ثبت فعالیت و یکپارچگی داده

### رویدادهای کسب‌وکار و مشتری

دو جریان جدا نگهداری می‌شوند:

- `audit_logs` برای عملیات حساس و اداری: تغییر نقش، دامنه، تنظیمات، قیمت، وضعیت پرداخت/سفارش، credential و export/delete داده. شامل پیش/پسِ پالایش‌شده، بازیگر، IP، request ID و زمان است.
- `activity_events` برای رفتار و عملیات کسب‌وکار/مشتری: ورود، مشاهده محصول، افزودن به سبد، checkout، ثبت/لغو سفارش، پرداخت، ارسال اعلان و تغییر موجودی. schema رویداد نسخه‌دار است و PII فقط در صورت نیاز عملیاتی و با حداقل داده ذخیره می‌شود.

رخدادها append-only هستند؛ update یا delete عادی برای آن‌ها وجود ندارد. retention، export و حذف/ناشناس‌سازی داده مشتری مطابق سیاست حریم خصوصی طراحی می‌شود، در حالی که حداقل داده لازم برای تکالیف مالی و امنیتی حفظ خواهد شد.

### امضای دیجیتال و زنجیره اعتبار

- برای هر نسخه از داده حساس، JSON canonical شامل شناسه، tenant، نسخه، محتوای تجاری و زمان ساخته و با SHA-256 digest می‌شود.
- digest با کلید Ed25519 سرویس امضا می‌شود؛ `key_id`، الگوریتم، digest و signature در `integrity_signatures` ذخیره می‌شود. کلید خصوصی هرگز در database، log یا repository نیست و در secret manager/HSM قابل میزبانی داخلی نگهداری می‌شود.
- نسخه‌های سفارش، پرداخت، سند مالی، رکورد موجودی، فاکتور، تنظیمات پرداخت، تغییر دامنه و audit checkpoint امضا می‌شوند. تغییر مجاز، نسخه جدید و امضای جدید ایجاد می‌کند؛ نسخه امضاشده قبلی باقی می‌ماند.
- audit log و activity event به‌صورت hash chain در سطح tenant نگهداری می‌شوند: هر رکورد digest رکورد پیشین را در خود دارد. در پایان هر بازه (پیش‌فرض روزانه)، head زنجیره امضا و خارج از دیتابیس عملیاتی در storage نسخه‌دار نگهداری می‌شود.
- API داخلی `VerifyIntegrity` برای بررسی فایل، رکورد و checkpoint وجود خواهد داشت. شکست اعتبارسنجی یک رخداد امنیتی با اولویت بالا است و مسیر تغییر داده حساس را متوقف می‌کند.

این امضا، مهر یکپارچگی و انتساب سامانه است؛ برای «امضای الکترونیکی دارای اثر حقوقیِ شخص» به فرایند احراز هویت و ارائه‌دهنده گواهی معتبرِ جداگانه نیاز است و در MVP ادعای جایگزینی آن را نمی‌کنیم.

### فایل‌ها

در دریافت هر فایل، سامانه نوع واقعی فایل، حجم و بدافزار را بررسی می‌کند، سپس از byteهای نهایی SHA-256 می‌گیرد. hash به‌همراه `tenant_id`، شناسه فایل، مسیر storage، نسخه و metadata مجاز canonical و امضا می‌شود. storage key فقط سروری، tenant-prefixed و غیرقابل‌حدس است؛ فایل پس از امضا immutable/versioned است و جایگزینی فایل، asset و امضای جدید می‌سازد. download با مجوز و URL کوتاه‌عمر انجام می‌شود.

## APIهای داخلی نسخه ۱

| مسیر | مجوز | کاربرد | وضعیت |
|---|---|---|---|
| `GET /api/v1/health` | عمومی | وضعیت سرویس | ✅ |
| `POST /api/v1/auth/login` | عمومی | ورود ایمیل/رمزعبور | ✅ |
| `POST /api/v1/auth/otp/request` | عمومی | درخواست OTP با محدودسازی نرخ | ✅ |
| `POST /api/v1/auth/otp/verify` | عمومی | تأیید OTP و دریافت session/token | ✅ |
| `POST /api/v1/auth/logout` | کاربر | پایان session | ✅ |
| `GET /api/v1/me` | کاربر | هویت و عضویت‌های مجاز | ✅ |
| `POST /api/v1/platform/tenants` | Platform Admin | ساخت فروشگاه و مالک اولیه | ✅ |
| `GET /api/v1/store/settings` | هر عضو فعال | مشاهدهٔ تنظیمات | ✅ |
| `PATCH /api/v1/store/settings/{key}` | Owner/Manager | ویرایش تنظیمات مجاز | ✅ |
| `GET /api/v1/store/domains` | هر عضو فعال | فهرست دامنه‌ها | ✅ |
| `POST /api/v1/store/domains` | Owner | ثبت دامنه (subdomain auto-verify) | ✅ |
| `PATCH /api/v1/store/domains/{domain}` | Owner | تنظیم primary یا وضعیت | ✅ |
| `GET /api/v1/store/members` | هر عضو فعال | فهرست اعضا | ✅ |
| `POST /api/v1/store/members` | Owner | دعوت عضو و تعیین نقش | ✅ |
| `PATCH /api/v1/store/members/{membership}` | Owner | تغییر نقش یا غیرفعال‌سازی (با محافظت Owner آخر) | ✅ |

خطاها از قالب یکپارچهٔ `{ code, message?, request_id, details?, errors? }` پیروی می‌کنند (جزئیات کامل و استراتژی بومی‌سازی در `docs/21-localization.md`، تصمیم `D-016`). `code` منبع حقیقت کلاینت است؛ `message` فقط برای محیط کسب‌وکار (انگلیسی) و با تشخیص از `Accept-Language`. مسیرهای حساس از idempotency key در جایی که ایجاد تکراری خطرساز است پشتیبانی می‌کنند.

## دامنه و زیردامنه

- برای هر فروشگاه فعال، زیردامنه `slug.<PLATFORM_BASE_DOMAIN>` پس از بررسی یکتایی رزرو می‌شود.
- دامنه اختصاصی ابتدا `pending_verification` است. تیم یا فروشگاه رکورد DNS موردنیاز را تنظیم می‌کند؛ پس از تأیید و آماده‌بودن TLS، `active` می‌شود.
- دامنه پرداخت باید `active`، primary و HTTPS-ready باشد. checkout در گام ۲ فقط روی چنین دامنه‌ای فعال خواهد شد.
- `PLATFORM_BASE_DOMAIN` و hostname پنل platform متغیر محیطی‌اند؛ هیچ دامنه تولیدی در کد hard-code نمی‌شود.

## تهدیدها و کنترل‌ها

| تهدید | کنترل |
|---|---|
| IDOR بین فروشگاه‌ها | tenant context اجباری، policy، scope و RLS؛ تست یکپارچه منفی برای هر منبع tenant-owned |
| جعل tenant با `tenant_id` یا Host | نپذیرفتن tenant_id ورودی؛ allowlist میزبان و resolver دامنه تأییدشده |
| ارتقای دسترسی | نقش فقط از membership سمت سرور؛ Owner آخر قابل حذف/تنزل نیست؛ audit تغییرات نقش |
| brute-force و سوءاستفاده OTP | rate-limit بر IP/شناسه، hash، expiry، cooldown و سقف تلاش |
| افشای credential ارسال | encryption در rest، redaction log، عدم بازگرداندن secret در API |
| جعل درخواست پنل | CSRF برای session، CORS محدود، cookie امن و TLS اجباری |
| دست‌کاری لاگ یا داده مالی | append-only ledger، hash chain، امضای Ed25519، checkpoint خارج از DB و verify پیش از عملیات حساس |
| جایگزینی یا آلودگی فایل | تشخیص نوع واقعی، محدودیت حجم، antivirus، SHA-256، امضای metadata/content و storage نسخه‌دار |
| افشای رفتار مشتری | حداقل‌سازی PII، retention، کنترل دسترسی tenant و export/delete audit‌شده |

## migration و داده اولیه

1. migrationهای Identity و Tenancy با کلیدهای خارجی، unique indexهای tenant-aware و جدول audit.
2. migrationهای RLS و policyهای PostgreSQL.
3. `PlatformAdminSeeder` فقط در صورت وجود متغیرهای `SEED_PLATFORM_ADMIN_EMAIL` و `SEED_PLATFORM_ADMIN_PASSWORD` اجرا می‌شود؛ رمز در repository ذخیره نمی‌شود.
4. seeder فروشگاه نمونه فقط برای local/test است.

## برنامه تست و معیار پذیرش

- واحد: policyهای نقش، host normalizer، OTP، رمزنگاری تنظیمات و audit redaction.
- یکپارچه: هر endpoint tenant-owned با tenant دیگر 403/404 می‌دهد؛ تغییر tenant_id در request اثری ندارد؛ member فاقد نقش لازم نمی‌تواند تنظیمات یا دامنه را تغییر دهد.
- امنیت: آزمون rate limit، session fixation، IDOR، spoofed host و privilege escalation.
- پذیرش: Platform Admin با seed قابل ساخت است؛ یک فروشگاه و Owner ایجاد می‌شود؛ Owner با ایمیل/رمز یا OTP وارد می‌شود؛ زیردامنه و دامنه اختصاصی در وضعیت درست می‌مانند؛ تمام تغییرات حساس audit می‌شوند.

## ترتیب پیاده‌سازی قابل بازبینی

1. ✅ ایجاد پروژه Laravel و ابزارهای quality، پیکربندی PostgreSQL/Redis و متغیرهای محیطی.
2. ✅ migration و مدل‌های tenant/user/membership/domain/settings/audit به‌همراه seed ایمن.
3. ✅ tenant resolver، middlewareها (`ResolveTenantFromHost`، `RequireTenantMembership`، `RequirePlatformAdmin`)، trait `BelongsToTenant` و تست tenant isolation.
4. ✅ auth ایمیل/رمز و OTP با adapterهای notification و rate limiting.
5. ✅ APIهای platform/store و audit log.
6. ✅ activity event، امضای Ed25519 و hash chain پایه.
7. ⏳ قرارداد و migration دفترکل مالی/موجودی، بدون فعال‌سازی workflow سفارش پیش از گام ۲.
8. ⏳ پنل Vue و structured log؛ health check و راهنمای اجرای محلی موجودند.

## rollout و بازگشت

این گام ابتدا فقط برای یک tenant آزمایشی فعال می‌شود. migrationها افزایشی‌اند و برای حذف ستون/داده در این گام برنامه‌ای ندارند. در رخداد امنیتی، دامنه/tenant قابل suspend، tokenها قابل revoke و کانال notification قابل disable است؛ هر عمل در audit ثبت می‌شود.
