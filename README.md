# Beta BOS

Beta BOS یک **Commerce OS سبک و ماژولار** برای کسب‌وکارهای کوچک ایرانی است که فروش خود را از شبکه‌های اجتماعی آغاز کرده‌اند و می‌خواهند کانال فروش مستقل داشته باشند.

هدف کوتاه‌مدت، عرضه سریع یک فروشگاه آنلاین قابل‌اعتماد است؛ هدف بلندمدت، تبدیل شدن به زیرساخت یکپارچه فروش و اداره کسب‌وکار است.

## پشتهٔ فنی

- **Backend:** Laravel 12 روی PHP 8.4.24
- **پایگاه داده:** PostgreSQL 16 (Docker)
- **Cache/Rate-limit:** Redis 7 (Docker) — با predis روی میزبان، phpredis در Docker
- **Auth:** Sanctum (token)؛ OTP موبایل با adapter قابل‌پیکربندی
- **پنل (مرحلهٔ فعال):** Vue 3 + TypeScript + Vite برای پنل حداقلی مالک

## اجرای محلی

هستهٔ API در `backend/` قرار دارد. دو راه برای اجرا وجود دارد: **روی میزبان** (سریع‌تر برای توسعه) یا **داخل Docker**.

### پیش‌نیازها

1. Docker Desktop نصب و در حال اجرا.
2. PHP 8.4 روی میزبان با افزونه‌های fileinfo، curl، sodium، gd، exif و intl. فایل `.php/php.ini` پروژه این افزونه‌ها را فعال می‌کند، پس همیشه از پرچم `-c .php/php.ini` استفاده کنید.

### گزینهٔ الف: اجرای سرویس‌ها در Docker + Laravel روی میزبان (توصیه‌شده)

```bash
# ۱) کپی env و تنظیم key
cp backend/.env.docker.example backend/.env
# در backend/.env مقادیر DB_HOST=127.0.0.1 و REDIS_CLIENT=predis را تأیید کنید.

# ۲) راه‌اندازی PostgreSQL و Redis
docker compose up -d postgres redis

# ۳) نصب وابستگی‌ها و migration/seed
cd backend
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini ../composer.phar install
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini artisan key:generate
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini artisan migrate --seed

# ۴) اجرای dev server
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini artisan serve
# → http://127.0.0.1:8000/api/v1/health
```

> **نکتهٔ curl:** اگر روی میزبان پروکسی محلی فعال است، همیشه `--proxy ''` به curl بدهید تا درخواست‌ها به `127.0.0.1` مستقیم برند.

### گزینهٔ ب: اجرای کامل در Docker

```bash
cp backend/.env.docker.example backend/.env
docker compose run --rm app php artisan key:generate
docker compose up --build
# → http://localhost:8000/api/v1/health
```

## تست

```bash
cd backend
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini artisan test
# یا برای دیدن جزئیات یک تست:
"C:/php/php-8.4.24/php.exe" -c ../.php/php.ini artisan test --filter=StoreMembersTest
```

تست‌ها روی SQLite درون‌حافظه‌ای اجرا می‌شوند و نیازی به PostgreSQL ندارند. هر endpoint حداقل یک happy path + یک security test دارد.

## نقطه شروع

- [چشم‌انداز](docs/00-vision.md)
- [MVP و مرزهای آن](docs/03-mvp.md)
- [طراحی گام پایه](docs/19-foundation-design.md)
- [بومی‌سازی و قالب خطا](docs/21-localization.md)
- [ثبت تصمیم‌ها](docs/18-decisions.md)
- [نقشه راه توسعه](docs/14-development-roadmap.md)
- [پرامپت‌های اجرای ماژول‌ها](prompts/README.md)

## اصل راهنما

«فروشگاه طراحی نمی‌کنیم؛ فروش آنلاین مستقل و قابل‌مدیریت را برای کسب‌وکارهای کوچک ممکن می‌کنیم.»
