# خط انتشار Beta BOS

## کاربرد

این فایل خط CI و deploy تسک T-518 را تعریف می‌کند. خط انتشار API، چهار app،
و media bridge را پوشش می‌دهد.

## مراحل کامل‌شده

- CI برای PHP 8.4 و Composer dependency نصب می‌کند.
- تست focused و suite کامل backend اجرا می‌شود.
- Pint اجرا می‌شود.
- Node 22 و `npm ci` برای چهار app اجرا می‌شود.
- build برای `site`، `store-admin`، `storefront` و `platform-admin` اجرا می‌شود.
- bundle frontend برای secret، token و private key بررسی می‌شود.
- Gitleaks و scan محلی tracked file اجرا می‌شوند.
- artifact backend، frontend و media bridge ساخته می‌شود.
- validator وجود فایل‌های لازم، نبود `.env` و نبود secret در artifact را بررسی می‌کند.
- staging قبل از production اجرا می‌شود.
- production فقط با GitHub Environment و approval مجاز است.
- rollback فقط با version immutable و workflow دستی اجرا می‌شود.

## متغیرهای محیطی

### CI

CI به secret production نیاز ندارد. `GITHUB_TOKEN` فقط برای Gitleaks استفاده می‌شود.

### staging

GitHub Environment `staging` باید این مقدارها را داشته باشد:

- Variable: `STAGING_DEPLOY_ADAPTER`
- Variable: `STAGING_DEPLOY_TARGET`
- Variable: `STAGING_MEDIA_BRIDGE_TENANT`
- Secret: `MEDIA_BRIDGE_SECRET`

### production

GitHub Environment `production` باید این مقدارها را داشته باشد:

- Variable: `PRODUCTION_DEPLOY_ADAPTER`
- Variable: `PRODUCTION_DEPLOY_TARGET`
- Variable: `PRODUCTION_MEDIA_BRIDGE_TENANT`
- Variable: `PRODUCTION_ROLLBACK_ADAPTER`
- Secret: `MEDIA_BRIDGE_SECRET`

backend secretهای `APP_KEY`، database، Redis و payment در secret store target
می‌مانند. این pipeline آن‌ها را در artifact یا frontend قرار نمی‌دهد.

## ترتیب deploy

1. artifact immutable را validate کن.
2. API را آماده کن و migration افزایشی را با `php artisan migrate --force` اجرا کن.
3. media bridge همان tenant را deploy کن.
4. فایل‌های چهار app را منتشر کن.
5. queue worker و scheduler را restart کن.
6. health check و smoke test را اجرا کن.
7. در staging تأیید کن؛ سپس production را با approval اجرا کن.

هر فروشگاه یک `MEDIA_BRIDGE_TENANT` و یک storage boundary دارد. client هرگز
`tenant_id` را به pipeline یا media bridge نمی‌فرستد. bridge فقط secret محیط را
از process environment می‌گیرد و secret در argument یا log قرار نمی‌گیرد.

## rollback

Workflow `rollback.yml` یک version immutable می‌گیرد. adapter باید release قبلی
را restore کند، worker را کنترل کند، health و smoke test را اجرا کند و نتیجه را
برگرداند. migration rollback فقط با precondition امن و طبق policy migration مجاز
است؛ تاریخچهٔ payment نباید حذف شود.

## proof

در ۲۰۲۶-۰۸-۱۹ این فرمان‌ها اجرا شدند:

- `node --test scripts/deployment-config.test.mjs`: روی Windows پنج تست passed و دو
  تست skipped شد؛ همان تست در Linux کانتینر Node هفت تست passed و صفر skipped داشت.
- `node scripts/validate-deployment-config.mjs`: موفق.
- `node scripts/validate-release-artifacts.mjs`: با artifact موقت کامل backend، چهار
  frontend و media bridge موفق؛ فایل موقت در `finally` حذف شد.
- actionlint 1.7.7: تمام workflowها معتبر.
- actionهای third-party با commit SHA یا digest بررسی‌شده pin شده‌اند.
- `node scripts/secret-scan.mjs`: موفق، ۸۱۶ tracked file.
- frontend bundle scan: چهار bundle بدون secret، credential یا endpoint محلی.
- full backend: ۳۹۷ تست و ۲۰۲۲ assertion، موفق.
- Pint: `{"tool":"pint","result":"passed"}`.
- build چهار app: هر چهار build موفق.
- `php artisan config:clear`: موفق.
- `git diff --check`: موفق.

## پیش‌نیاز عملیاتی بیرونی

این task پیاده‌سازی repository pipeline را کامل می‌کند و به‌دلیل نبود محیط بیرونی
blocked نیست. اجرای واقعی production هنوز به deploy adapter، registry، DNS/TLS و
secret store نیاز دارد. کوچک‌ترین اقدام بیرونی، ایجاد adapter اجرایی در runner
محافظت‌شده و تنظیم Variable/Secretهای جدول بالا در GitHub Environment است.

## مالکیت محتوا

این فایل مالک قرارداد pipeline و proof T-518 است. برنامهٔ محیط production در
`17-production-environment-plan.md` مرجع topology و runtime باقی می‌ماند.
