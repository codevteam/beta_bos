# کیفیت، عملیات و انتشار

## کاربرد

این فایل روند اجرای تغییر، آزمون، امنیت عملیاتی، rollback، backup و شرایط تحویل را تعریف می‌کند.

## روند تغییر

1. `AGENTS.md` و فایل مالک موضوع را بخوان.
2. کد مرتبط و آزمون موجود را بررسی کن.
3. وضعیت واقعی را کوتاه گزارش کن.
4. ابتدا آزمون نقص یا رفتار جدید را اضافه کن.
5. کمترین تغییر production را اعمال کن.
6. focused test، suite کامل و Pint را اجرا کن.
7. سند مالک و status فاز را فقط با proof به‌روز کن.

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
- `panel.store-1.beta-bos.test/api/v1/health` از gateway پاسخ موفق داد.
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
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --filter=CatalogAtomicity
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' vendor\bin\pint --test
```

`bootstrap/cache/config.php` runtime state است. قبل از تحلیل شکست، config را clear کن. `.env`، `vendor`، cache و خروجی آزمون وارد commit نمی‌شوند.

## انتشار

قبل از commit یا push:

- `git status` را بررسی کن.
- branch و remote را بررسی کن.
- فقط فایل مرتبط را stage کن.
- پیام commit دقیق و انگلیسی باشد.
- history بازنویسی نشود.
- اگر remote یا branch مبهم است، توقف کن و گزارش بده.
