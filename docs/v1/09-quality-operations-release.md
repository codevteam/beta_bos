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

در رخداد production، rollback به آخرین وضعیت سالم بر patch دستی مقدم است؛ مگر اینکه دامنه رخداد محدود و patch امن اثبات شود.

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

