# Runbook استقرار، Rollback و Incident Response

**نسخه:** ۱.۰.۰  
**تاریخ:** ۲۰۲۶-۰۸-۱۳  
**مالک:** تیم پایه Beta BOS

## ۱. استقرار (Deployment)

### ۱.۱ پیش‌نیازها

- نسخهٔ PHP `8.4.24` و Composer نصب باشند.
- PostgreSQL `16` و Redis `7` قابل دسترس باشند.
- `.env` production تنظیم شده باشد (مشاهدهٔ بخش `env-checklist.md`).
- دسترسی به container/VM هدف یا repository slug موجود باشد.

### ۱.۲ مراحل استقرار

```bash
# 1. وارد شاخهٔ هدف شوید
git checkout main
git pull origin main

# 2. وابستگی‌ها را نصب کنید
cd backend
composer install --no-dev --optimize-autoloader

# 3. migrations را اجرا کنید
php artisan migrate --force

# 4. cache را پاک و بسازید
php artisan config:clear
php artisan route:cache
php artisan view:cache

# 5. frontend را بسازید
cd ../apps/storefront
npm ci
npm run build

cd ../apps/store-admin
npm ci
npm run build

cd ../apps/platform-admin
npm ci
npm run build

# 6. سرویس‌ها را reload کنید
sudo systemctl reload php8.4-fpm
sudo systemctl reload nginx
```

### ۱.۳ بررسی‌های فوری بعد از استقرار

```bash
# Health check
curl -s https://<tenant-domain>/api/v1/health | jq

# Security headers
curl -sI https://<tenant-domain>/api/v1/health | grep -i "x-frame-options\|x-content-type-options\|strict-transport"

# Request ID presence
curl -s https://<tenant-domain>/api/v1/health -D - | grep -i "x-request-id"
```

## ۲. Rollback

### ۲.۱ شرایط rollback

- خطای ۵xx بالای ۲٪ در ۵ دقیقهٔ اخیر.
- شکست در checkout/payment.
- regression در catalog یا media.
- خطای امنیتی یا نشت داده.

### ۲.۲ مراحل rollback

```bash
# 1. نسخهٔ قبلی را پیدا کنید
git log --oneline -10

# 2. به commit قبلی بازگردید
git revert <bad-commit-hash>
git push origin main

# 3. cache را پاک کنید
cd backend
php artisan config:clear
php artisan route:cache
php artisan view:cache

# 4. سرویس‌ها را reload کنید
sudo systemctl reload php8.4-fpm
sudo systemctl reload nginx
```

### ۲.۳ بررسی پس از rollback

```bash
# Health check
curl -s https://<tenant-domain>/api/v1/health

# Smoke test سریع
curl -s https://<tenant-domain>/api/v1/public/categories | jq '.data | length'
```

## ۳. Incident Response

### ۳.۱ طبقه‌بندی شدت

| سطح | تعریف | پاسخ | زمان هدف |
|-----|-------|------|---------|
| P1 | outage کامل یا نشت داده |立即 اطلاع به تیم فنی ومالک | ۱۵ دقیقه |
| P2 | شکست در checkout/payment |立即 اطلاع به تیم فنی | ۳۰ دقیقه |
| P3 | regression در catalog | ثبت ticket و برطرف‌سازی در sprint بعدی | ۲ ساعت |
| P4 | مشکل косمیک UI | ثبت ticket | ۱ روز |

### ۳.۲ مراحل پاسخ به حادثه

1. **تشخیص:** monitoring یا report کاربر.
2. **تثبیت:** اطلاعات اولیه را جمع‌آوری کنید (request-id، timestamp، tenant، خطا).
3. **اح Wesley:** تعیین کنید آیا rollback لازم است یا خیر.
4. **برطرف‌سازی:** بر اساس runbook عمل کنید.
5. **پیگیری:** پس از رفع، منشاء مشکل را پیدا و رفع کنید.
6. **پس‌ازحادثه:** روند را مستند کنید و lesson learned را ثبت کنید.

### ۳.۳ نقاط تماس

- تیم فنی: Slack #beta-bos-incident
- مالک/مدیر محصول: [شماره تماس]
- پشتیبان‌گیری: [شماره تماس]

## ۴. مانیتورینگ

### ۴.۱ نقاط کلیدی

- `api.log`: تمام درخواست‌های backend.
- `laravel.log`: خطاهای فریم‌ورک.
- `audit_logs`: عملیات حساس.
- Database: اندازه، اندازه، replication lag.

### ۴.۲ هشدارها

- نرخ خطای ۵xx بالای ۲٪.
- زمان پاسخ بالای ۲ ثانیه برای endpoints مشتری.
- تعداد failed login بالای ۱۰ در ۵ دقیقه.
- stock منفی برای هر variant.
