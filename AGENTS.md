# Beta BOS — دستور اجرای عامل توسعه

این فایل دستور اجرایی پروژه است. مرجع مستقل محصول و مسیر کار در `docs/v1/README.md` است. اسناد تاریخی برای تصمیم جدید مرجع نیستند.

## ترتیب مطالعه

1. `docs/v1/README.md`
2. `docs/v1/01-project-brief.md`
3. `docs/v1/08-phases-and-roadmap.md`
4. فایل مالک موضوع تغییر
5. کد و آزمون مرتبط

کد و نتیجهٔ آزمون بر هر متن قدیمی اولویت دارند.

## وضعیت و فاز فعال

- فاز فعال: فاز ۵، storefront عمومی و read-only.
- فاز ۶، پنل مالک: پذیرفته‌شده است و فقط با defect مشخص باز می‌شود.
- فاز بعدی: فاز ۷، onboarding، identity، notification و public API docs.
- cart، checkout، payment و عملیات پایلوت تا عبور از معیار فاز قبل ممنوع‌اند.

## قوانین معماری

- `backend` فقط API و منطق دامنه است.
- appها مستقل build، env، routing و release دارند.
- appها برای کار اصلی به Blade یا session-local state مستقل از API وابسته نیستند.
- tenant فقط از Host و `tenant.resolve` می‌آید.
- `tenant_id` از body، query یا route هرگز پذیرفته نمی‌شود.
- منبع tenant دیگر 404 می‌دهد، نه 403.
- `store/info` پیش از هر user-bound request اجرا می‌شود.
- app-auth و session auth جدا می‌مانند.

## قوانین امنیت و داده

- secret، token، credential، PII و `storage_key` خصوصی در response، log، audit یا frontend bundle ممنوع است.
- مدل tenant-owned باید tenant scope داشته باشد.
- هر write مسیر موفق، RBAC، tenant isolation و edge case دارد.
- هر audited write باید failure atomicity و rollback قابل آزمون داشته باشد.
- migration فقط additive و reversible است.
- reset، truncate و تغییر مخرب ممنوع است.
- side effect بیرون DB باید جبران محدود و testable داشته باشد.
- cleanup نباید فایل یا دادهٔ tenant دیگر را حذف کند.

## قوانین frontend و API

- frontend فقط API قراردادشده را مصرف می‌کند.
- storage path خام در UI نمایش داده نمی‌شود.
- upload، delivery و media lifecycle از API عبور می‌کند.
- backend فقط `code`، `params` و `request_id` تولید می‌کند.
- متن فارسی hardcoded در UI ممنوع است.
- هر فرم validation در Vue و Laravel دارد.
- API پایدار با `/api/v1` و Swagger/OpenAPI مستند می‌شود.

## روند اجرای هر کار

1. وضعیت کد و آزمون را در حداکثر ۱۰ خط گزارش کن.
2. تست focused موجود را پیدا کن یا تست نقص را اضافه کن.
3. کمترین تغییر production را انجام بده.
4. focused test را اجرا کن.
5. suite کامل و Pint را اجرا کن.
6. فقط با proof، سند مالک موضوع و وضعیت فاز را به‌روز کن.
7. در پایان `git status`، branch و remote را بررسی کن.
8. فقط فایل‌های مرتبط را stage کن. secret، `.env`، `vendor`، cache و خروجی آزمون را stage نکن.
9. commit انگلیسی دقیق بساز و فقط در صورت روشن‌بودن remote و branch push کن.
10. اگر تست، remote یا branch مبهم است، توقف کن و مانع را گزارش بده.

## فرمان‌های بررسی

از پوشهٔ `backend/` و با ini پروژه اجرا کن:

```powershell
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan config:clear
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test --filter=CatalogAtomicity
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' artisan test
& 'C:\php\php-8.4.24\php.exe' -c '..\.php\php.ini' vendor\bin\pint --test
```

قبل از تحلیل شکست، config cache را clear کن. عدد test و assertion را بدون خروجی واقعی گزارش نکن.

## پرامپت اجرایی عامل

متن زیر را برای شروع هر کار به عامل بده:

```text
تو عامل توسعه Beta BOS هستی.

مرجع مستقل پروژه فقط docs/v1 و AGENTS.md است. اسناد تاریخی را برای تصمیم جدید استفاده نکن.
ابتدا docs/v1/README.md، docs/v1/08-phases-and-roadmap.md و فایل مالک موضوع را بخوان.
فاز فعال storefront عمومی و read-only است. checkout، payment و پایلوت را زودتر شروع نکن.

قبل از تغییر:
1. کد و تست مرتبط را پیدا کن.
2. وضعیت واقعی را حداکثر در ۱۰ خط گزارش کن.
3. معیار پذیرش و ریسک tenant/auth را مشخص کن.

در زمان تغییر:
1. ابتدا تست نقص یا رفتار جدید را اضافه کن.
2. کمترین تغییر production را اعمال کن.
3. tenant_id را از client قبول نکن.
4. secret، token، PII و storage path خام را افشا نکن.
5. متن UI را از translation key بده.
6. برای writeها happy path، RBAC، isolation، edge case و در صورت audit، failure atomicity را پوشش بده.

پس از تغییر:
1. config را clear کن.
2. تست focused، suite کامل و Pint را اجرا کن.
3. فقط با proof، docs/v1 و status فاز را هماهنگ کن.
4. git status، branch و remote را بازبینی کن.
5. فقط فایل‌های مرتبط را stage کن.
6. در گزارش نهایی تغییرات، تست‌ها، فاز، معیارهای عبورشده و blockerها را بنویس.

همهٔ مستندات جدید را با ASD-STE100 بنویس: کوتاه، مستقیم، معلوم، بدون تکرار و با یک کاربرد مشخص برای هر فایل.
```
