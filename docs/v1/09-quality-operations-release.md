# کیفیت، عملیات و انتشار

## کاربرد

این فایل روند اجرای تغییر، آزمون، امنیت عملیاتی، rollback، backup و شرایط تحویل را تعریف می‌کند.

## روند تغییر

1. `AGENTS.md`، بخش `Graphify knowledge-graph workflow` در `README.dev.md` و
   فایل مالک موضوع را بخوان.
2. پیش از exploration گسترده، از Graphify برای یافتن وابستگی‌ها و فایل‌های مرتبط
   استفاده کن؛ سپس source و آزمون لازم را مستقیم تأیید کن.
3. وضعیت واقعی را کوتاه گزارش کن.
4. ابتدا آزمون نقص یا رفتار جدید را اضافه کن.
5. کمترین تغییر production را اعمال کن.
6. focused test، suite کامل و Pint را اجرا کن.
7. سند مالک و status فاز را فقط با proof به‌روز کن.
8. graph relevance تغییر نهایی را بررسی کن و نگهداری Graphify را طبق
   `README.dev.md` انجام یا وضعیت عدم‌نیاز/شکست آن را گزارش کن.

## معیار کیفیت

- هر write مسیر موفق، RBAC، isolation و edge case دارد.
- هر audited write failure atomicity دارد.
- side effect بیرون DB جبران محدود و testable دارد.
- secret و PII در response، log، audit و bundle نیست.
- migration additive و reversible است.
- public/private media policy از backend می‌آید.
- هیچ عدد آزمون بدون تاریخ و خروجی واقعی منتشر نمی‌شود.

## عملیات

برای پایلوت این موارد لازم است:

- health check و smoke check.
- request ID و log امن.
- monitoring و alerting پایه.
- runbook incident و rollback.
- backup برای PostgreSQL، Redis و media.
- restore drill واقعی.
- TLS و security headers.
- policy export، delete و retention.

### وضعیت فعلی

| آیتم | وضعیت | proof |
|------|-------|-------|
| health check | سبز | `/api/v1/health` 200 + تست `HealthEndpointTest` |
| request ID | سبز | `X-Request-Id` در همه responseها + تست‌های `Phase9ObservabilityTest` و `RequestIdAndErrorHandlingTest` |
| security headers | سبز | `SecurityHeadersMiddleware` فعال + تست `Phase9ObservabilityTest` |
| error response | سبز | JSON error با `code`، `message`، `request_id` + تست `RequestIdAndErrorHandlingTest` |
| tenant isolation | سبز | ۲۹ تست `AppSeparationAcceptanceTest` سبز |
| auth boundaries | سبز | platform/store/customer جدا + تست‌های مربوطه |
| build چهار app | سبز | site، storefront، store-admin، platform-admin |
| suite کامل | سبز | ۳۱۱ passed (۹۶۳ assertions) |
| Pint | سبز | passed |
| rollback runbook | مستند | runbookهای release و incident در v1؛ وابستگی به v0 مجاز نیست |
| backup/restore package | آماده | `scripts/backup-*` و `scripts/restore-*` + `docs/v1/11-restore-drill-runbook.md` |
| restore drill | سبز در محیط drill ایزوله | restore هر سه جزء موفق؛ RPO/RTO در `11-restore-drill-runbook.md` ثبت شده |

## اجرای T-519 — monitoring و incident readiness

پیاده‌سازی repository-owned برای T-519 کامل است:

- `/api/v1/health` اتصال database و cache را بررسی می‌کند. در failure، فقط
  `degraded` و وضعیت هر check را برمی‌گرداند و HTTP 503 می‌دهد.
- `php artisan monitoring:check` هر دقیقه از scheduler اجرا می‌شود. این فرمان
  health، failed jobs، queue backlog، paymentهای pending قدیمی، notificationهای
  failed و freshness backupهای PostgreSQL، Redis و media را بررسی می‌کند.
- فرمان فقط status و نام check را چاپ می‌کند. payload job، exception message،
  credential، secret و مسیر backup را چاپ نمی‌کند. failure با exit code 1 و
  `monitoring.alert` در log ثبت می‌شود.
- رخداد `queue.job_failed`، شکست نهایی callback پرداخت و شکست notification با
  class exception و شناسهٔ محدود یا fingerprint ثبت می‌شوند. request ID ورودی
  نیز به شناسهٔ printable با طول محدود تبدیل می‌شود.
- backup scriptها در failure status امن ثبت می‌کنند. Redis password به‌صورت
  argument به process داده نمی‌شود و از `REDISCLI_AUTH` استفاده می‌شود.

متغیرهای کنترل پایش:

```text
MONITORING_QUEUE_BACKLOG_THRESHOLD=100
MONITORING_STALE_PAYMENT_MINUTES=15
MONITORING_POSTGRES_BACKUP_MAX_AGE_HOURS=26
MONITORING_REDIS_BACKUP_MAX_AGE_HOURS=192
MONITORING_MEDIA_BACKUP_MAX_AGE_HOURS=192
MONITORING_BACKUP_POSTGRES_DIR=/backups/postgres
MONITORING_BACKUP_REDIS_DIR=/backups/redis
MONITORING_BACKUP_MEDIA_DIR=/backups/media
```

در production، سه مسیر backup باید به storage جدا، encrypted و offline متصل
باشند. نبود provider بیرونی APM/alert، Redis محلی یا target عملیاتی restore
این proof repository را باطل نمی‌کند؛ این موارد prerequisite عملیاتی هستند.

### proof T-519 در ۲۰۲۶-۰۸-۱۹

- focused `MonitoringReadinessTest`: ۱۳ تست و ۴۷ assertion سبز. این تست‌ها
  backlog از اتصال فعال صف، failureهای payment و notification، statusهای safe
  backup، و HTTP 503 health را پوشش می‌دهند.
- focused Redis restore test با WSL/Linux: ۴ تست، ۴ passed، ۰ skipped. شکست
  `FLUSHALL`، `SHUTDOWN` و `DBSIZE` exit code غیرصفر دادند و `completed` چاپ نشد.
- suite کامل backend: ۴۱۱ تست و ۲۰۷۲ assertion سبز.
- Pint: `{"tool":"pint","result":"passed"}`.
- build چهار app با `npm run build --workspaces --if-present`: platform-admin،
  site، store-admin و storefront همگی با Vite موفق شدند.
- syntax check هر شش script backup/restore با `bash -n` موفق شد.
- secret scan: `Secret scan passed for 822 tracked files.`
- backup integrity برای gzip PostgreSQL، tar.gz media و policy فرمت RDB Redis
  بررسی می‌شود. فایل missing، zero-byte، stale یا corrupted status غیر OK می‌دهد.
- اجرای واقعی `monitoring:check` بدون Redis محلی، JSON امن با status `failed` و
  exit code 1 داد؛ این failure واقعی و قابل alert است و stack trace، secret یا
  مسیر backup در خروجی command نیامد.

### blocker

محیط drill ایزوله برای PostgreSQL، Redis و media آماده و اجرا شده است. بستهٔ
scriptها و runbook با proof واقعی تأیید شده‌اند. برای انتشار production، اجرای
همین drill روی target عملیاتی هنوز یک کنترل انتشار جداگانه است.

## proof محیط توسعه

در ۲۰۲۶-۰۸-۱۸ این موارد در محیط محلی بررسی شد:

- compose core شامل gateway، API، site، platform-admin، PostgreSQL و Redis اجرا شد.
- `beta-bos.test`، `api.beta-bos.test/api/v1/health` و `admin.beta-bos.test` پاسخ موفق دادند.
- ثبت فروشگاه از `beta-bos.test/store-register` موفق شد و tenant آزمایشی `store-1` ساخته شد.
- compose فروشگاه شامل storefront، store-admin و media bridge اجرا شد.
- `panel.store1.test/api/v1/health` از gateway پاسخ موفق داد.
- build کانتینری frontend با API نسبی `/api/v1` و auth هم‌دامنه اصلاح شد؛ آدرس localhost در bundle محیط compose استفاده نمی‌شود.

این proof فقط برای مسیر توسعه است و جایگزین restore drill یا پذیرش production نیست.

## مرجع runbook

runbookهای v1 مستقل از v0 هستند. برای rollback از مستندهای v1 و برای restore از
`docs/v1/11-restore-drill-runbook.md` استفاده شود.

## تغییر وضعیت T-507

restore drill ایزوله با proof واقعی اجرا شد. PostgreSQL، Redis و media پس از
شبیه‌سازی failure به markerهای اصلی برگشتند. بنابراین blocker مربوط به اجرای
drill رفع شد و T-507 از `ACTIVE/BLOCKED` به `DONE` تغییر کرد. این proof برای
محیط production-like محلی معتبر است؛ قبل از انتشار production باید همان runbook
با target عملیاتی و owner تأییدشده تکرار شود.

## فرمان‌های اجباری

از پوشه `backend/` اجرا کن:

```powershell
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan config:clear
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' bash scripts/setup-test-db.sh
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --configuration phpunit.pgsql.xml --filter=CatalogAtomicity
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --configuration phpunit.pgsql.xml
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' vendor\bin\pint --test
```

مسیر رسمی تست backend روی PostgreSQL 16 و پایگاه‌دادهٔ `beta_bos_test` است
(`phpunit.pgsql.xml`). SQLite پشتیبانی نمی‌شود.

`bootstrap/cache/config.php` runtime state است. قبل از تحلیل شکست، config را clear کن. `.env`، `vendor`، cache و خروجی آزمون وارد commit نمی‌شوند.

## انتشار

قبل از commit یا push:

- `git status` را بررسی کن.
- branch و remote را بررسی کن.
- فقط فایل مرتبط را stage کن.
- پیام commit دقیق و انگلیسی باشد.
- history بازنویسی نشود.
- اگر remote یا branch مبهم است، توقف کن و گزارش بده.
