# Beta BOS — Backend

API بک‌اند پلتفرم فروشگاهی چندمستاجری Beta BOS. این سرویس هستهٔ احراز هویت،
مدیریت tenant/فروشگاه، کاتالوگ محصول و چرخهٔ سفارش تا پرداخت را (بر اساس
مسیر MVP) فراهم می‌کند.

معماری: **modular monolith** چندمستاجری روی Laravel 12 / PHP 8.4، با
PostgreSQL 16 و Redis 7. جزئیات طراحی در `docs/` (به‌ویژه `03-mvp.md`،
`19-foundation-design.md` و `22-mvp-handoff.md`) آمده است.

## پیش‌نیازها

- **PHP 8.4** (نسخهٔ نصب‌شده روی میزبان توسعه: 8.4.24) با افزونه‌های
  `pdo_pgsql`، `pgsql`، `gd`، `exif`، `intl`، `curl`، `fileinfo`، `openssl` و
  **`sodium`**.
- **PostgreSQL 16** و **Redis 7** (لوکال یا درون Docker).
- **Composer**.

> اگر افزونه‌های لازم روی PHP لوکال فعال نیستند، از `php.ini` اختصاصی پروژه
> در `.php/php.ini` استفاده کنید (قرارداد D-010). این فایل همهٔ افزونه‌های
> بالا را فعال می‌کند.

## نصب و راه‌اندازی (لوکال)

```bash
# ۱) وابستگی‌ها
composer install

# ۲) تنظیم متغیرهای محیطی
cp .env.example .env
# مقادیر DB/Redis/دامنه را مطابق محیط خود ویرایش کنید (روی production هرگز
# APP_DEBUG=true نگه ندارید).

# ۳) کلید برنامه
php artisan key:generate

# ۴) ساخت schema
php artisan migrate --seed
```

برای اجرای سادهٔ لوکال با PHP داخلی روی میزبان ویندوزی می‌توانید از
wrapper `.php/php.cmd` استفاده کنید تا `php.ini` پروژه به‌طور خودکار اعمال
شود:

```bash
../.php/php.cmd artisan serve   # از مسیر backend/
```

برای اجرای کامل با PostgreSQL/Redis از Docker Compose ریشهٔ پروژه استفاده
کنید (`docker-compose.yml`):

```bash
docker compose up -d
```

## اجرای تست‌ها و formatter

پروژه از قرارداد D-010 پیروی می‌کند: تمام دستورات PHP باید با `php.ini`
اختصاصی پروژه اجرا شوند (`../.php/php.ini` از مسیر `backend/`). این فایل
افزونهٔ `sodium` را بارگذاری می‌کند که برای تست‌های امضای یکپارچگی
(Ed25519) ضروری است.

```bash
PHP=/c/php/php-8.4.24/php.exe
INI=../.php/php.ini

# کل test suite (PostgreSQL — مسیر رسمی)
$PHP -c $INI artisan test --configuration phpunit.pgsql.xml

# فقط یک فایل/متد
$PHP -c $INI artisan test --configuration phpunit.pgsql.xml --filter=StoreDomainsTest

# بررسی قالب‌بندی (بدون تغییر)
$PHP -c $INI vendor/bin/pint --test

# اعمال قالب‌بندی
$PHP -c $INI vendor/bin/pint
```

> `artisan test` یک زیرپروسهٔ PHPUnit جدا باز می‌کند. در پروژه یک
> `App\Console\Commands\TestCommand` سفارشی، فلگ `-c <ini>` را به آن
> زیرپروسه تزریق می‌کند تا قرارداد D-010 به‌صورت خودکار رعایت شود؛ به همین
> دلیل نیازی به پاس‌کردن دستی `-c` در `artisan test` نیست.

## متغیرهای محیطی کلیدی

| متغیر | توضیح |
| --- | --- |
| `APP_DEBUG` | فقط روی محیط توسعه `true`؛ در production حتماً `false`. |
| `APP_LOCALE` / `APP_FALLBACK_LOCALE` | زبان پیش‌فرض (`fa`) و زبان پشتیبان (`en`). |
| `DB_*` | تنظیمات PostgreSQL (`pgsql`). محیط تست روی پایگاه‌دادهٔ مجزای `beta_bos_test` اجرا می‌شود (SQLite پشتیبانی نمی‌شود). |
| `REDIS_CLIENT` | روی میزبان `predis`، در Docker `phpredis` (D-009). |
| `CACHE_STORE` / `QUEUE_CONNECTION` | پیش‌فرض `redis`. |
| `PLATFORM_BASE_DOMAIN` | دامنهٔ پایهٔ پلتفرم برای حل tenant از Host (مثلاً `beta-bos.test`). |
| `PLATFORM_ADMIN_HOST` | hostname پنل پلتفرم (مثلاً `admin.beta-bos.test`)؛ روی آن هیچ tenant‌ای حل نمی‌شود. |
| `SERVICES_INTEGRITY_KEY_PAIR` | کلید خصوصی Ed25519 برای امضای یکپارچگی داده (hex). در production از secret manager تزریق شود؛ اگر خالی باشد، یک کلید موقت تولید می‌شود و هشدار لاگ می‌شود. |
| `SERVICES_INTEGRITY_KEY_ID` | شناسهٔ کلید عمومی امضا (اختیاری). |

## معماری چندمستاجری به‌اختصار

- حل tenant **صرفاً** از Host header با `ResolveTenantFromHost` انجام
  می‌شود و هرگز از body/query/route parameter پذیرفته نمی‌شود (D-008).
- Trait `BelongsToTenant` یک global scope و یک hook `creating` اضافه می‌کند
  تا رکوردها به tenant حل‌شده محدود شوند (D-011).
- ترتیب اجرای middleware طوری تنظیم شده که حل tenant و بررسی عضویت
  **قبل از** route-model binding انجام شوند (D-013؛ پیاده‌سازی در
  `bootstrap/app.php` با `prependToPriorityList`).
- Platform Admin فقط روی `PLATFORM_ADMIN_HOST` و بدون tenant context
  فعالیت می‌کند.

قراردادهای کامل در `docs/18-decisions.md` و `docs/19-foundation-design.md`
مستند شده‌اند.

## ساختار پوشه‌ها

```
app/
├── Console/Commands/   # TestCommand سفارشی و سایر دستورات
├── Contracts/          # اینترفیس‌ها (IntegritySigner, SmsProvider, ...)
├── Enums/              # MembershipRole, TenantStatus, ...
├── Http/
│   ├── Controllers/Api/V1/   # Auth, Me, Platform, Store
│   └── Middleware/           # tenant.resolve / platform.admin / tenant.member
├── Infrastructure/      # پیاده‌سازی‌ها: Security, Notifications, Persistence
├── Models/              # Eloquent models + Concerns/BelongsToTenant
├── Services/            # AuditLogger, DbHashChainService, ...
└── Tenancy/             # TenantContext, HostNormalizer, TenantRepository

routes/api.php           # نسخه‌بندی‌شده در /api/v1
database/migrations/     # migration‌های افزایشی و قابل rollback
tests/                   # Feature, Unit, Helpers (ActsAsTenantMember)
```

## قواعد مشارکت

1. هر PR فقط یک ماژول/هدف روشن داشته باشد (بند ۲ handoff).
2. هر endpoint tenant-owned باید حداقل یک happy path و یک تست دسترسی
   tenant دیگر داشته باشد (بند ۳ handoff).
3. `tenant_id` هرگز از body/query/route پذیرفته نشود (بند ۴ handoff).
4. پیش از تحویل: `pint`، `artisan test` و کل suite را اجرا و نتیجه را در
   PR ثبت کنید (بند ۸ handoff).
5. اگر تصمیم محصولی جدید لازم شد، ابتدا آن را به `docs/18-decisions.md`
   اضافه کنید؛ حدس نزنید (بند ۹ handoff).

## وضعیت فعلی (مرحلهٔ ۰ — تثبیت خط مبنا)

- `artisan test`: سبز.
- `pint --test`: سبز.
- مرحلهٔ بعدی مطابق `docs/22-mvp-handoff.md`: مرحلهٔ ۱ — کاتالوگ و رسانه.
