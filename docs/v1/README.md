# مستندات مستقل Beta BOS v1

## کاربرد

این پوشه مرجع کامل و مستقل پروژه است. اسناد تاریخی در تصمیم‌های جدید مرجع نیستند.

کد، آزمون و تنظیمات واقعی بر متن این اسناد اولویت دارند. اگر اختلافی دیده شد، ابتدا کد و آزمون را بررسی کن. سپس سند مالک همان موضوع را اصلاح کن.

## اصل ثابت نگارش

تمام اسناد v1 باید از ASD-STE100 پیروی کنند:

- یک جمله، یک پیام.
- جمله کوتاه و مستقیم باشد.
- فعل معلوم استفاده شود.
- واژه فنی در اولین استفاده تعریف شود.
- از عبارت مبهم و وعده بدون معیار استفاده نشود.
- هر فایل یک کاربرد و یک موضوع اصلی داشته باشد.
- وضعیت با یکی از این واژه‌ها نوشته شود: `فعال`، `پذیرفته‌شده`، `بعدی`، `پارک‌شده`، `خارج از دامنه`.
- عدد آزمون یا پیشرفت فقط با خروجی واقعی و تاریخ گزارش شود.
- تصمیم، دلیل و معیار پذیرش از هم جدا نوشته شوند.

این اصل، قانون ثابت نگارش پروژه است.

## ترتیب مطالعه

1. [خلاصه محصول و مدیریت پروژه](01-project-brief.md)
2. [مدل کسب‌وکار و دامنه محصول](02-business-and-product.md)
3. [ماژول‌ها و نقش‌ها](03-modules-and-roles.md)
4. [معماری و قراردادهای فنی](04-architecture-and-contracts.md)
5. [هویت، tenant و امنیت](05-identity-tenancy-security.md)
6. [جریان‌های کاربر، ثبت‌نام و اعلان](06-user-flows-and-notifications.md)
7. [رسانه، بومی‌سازی و قرارداد خطا](07-media-localization-errors.md)
8. [فازها و مسیر پیشرفت](08-phases-and-roadmap.md)
9. [کیفیت، عملیات و انتشار](09-quality-operations-release.md)
10. [قابلیت‌های آینده و قواعد تصمیم](10-future-and-decisions.md)
11. [Restore Drill Runbook](11-restore-drill-runbook.md)
12. [معماری رسانهٔ tenant](12-tenant-media-storage.md)
13. [محیط توسعه و دامنه‌ها](13-dev-environments-and-domains.md)
14. [گیت پرداخت و سیاست پرداخت](14-payment-gate-gate.md)
15. [Checklist انتشار پایلوت](15-pilot-release-checklist.md)
16. [برنامه QA پایلوت](16-pilot-qa-plan.md)
17. [برنامهٔ محیط production](17-production-environment-plan.md)
18. [خط انتشار](18-deployment-pipeline.md)
19. [برنامهٔ بازبینی امنیت T-521](19-t521-security-review-plan.md)
20. [برنامهٔ اجرای پایلوت و وابستگی‌های بیرونی](20-pilot-execution-and-dependencies.md)
21. [نقشهٔ commerce و accounting](21-commerce-and-accounting-roadmap.md)
22. [توپولوژی توسعه و مالکیت زیرساخت](22-local-topology-and-ownership.md)

## قانون مالکیت محتوا

| موضوع | فایل مالک |
|---|---|
| هدف، وضعیت، ریسک و معیار مدیریت | `01-project-brief.md` |
| مشتری، درآمد و دامنه محصول | `02-business-and-product.md` |
| ماژول‌ها، نقش‌ها و بسته‌ها | `03-modules-and-roles.md` |
| appها، backend، API و پشته فنی | `04-architecture-and-contracts.md` |
| auth، tenant، هویت و امنیت | `05-identity-tenancy-security.md` |
| ثبت‌نام، bootstrap، سفارش و اعلان | `06-user-flows-and-notifications.md` |
| رسانه، ترجمه، validation و error | `07-media-localization-errors.md` |
| فاز، تقدم، معیار عبور و backlog | `08-phases-and-roadmap.md` |
| آزمون، rollback، backup و release | `09-quality-operations-release.md` |
| restore drill | `11-restore-drill-runbook.md` |
| ایده‌های خارج از مسیر و تصمیم‌های آینده | `10-future-and-decisions.md` |
| storage و delivery مدیای فروشگاه | `12-tenant-media-storage.md` |
| محیط توسعه و دامنه‌ها | `13-dev-environments-and-domains.md` |
| پرداخت، sandbox و callback | `14-payment-gate-gate.md` |
| checklist انتشار پایلوت | `15-pilot-release-checklist.md` |
| QA پایلوت | `16-pilot-qa-plan.md` |
| محیط production و plan | `17-production-environment-plan.md` |
| pipeline، deploy و rollback | `18-deployment-pipeline.md` |
| بازبینی امنیت T-521 | `19-t521-security-review-plan.md` |
| اجرای پایلوت و سرویس‌های بیرونی | `20-pilot-execution-and-dependencies.md` |
| commerce پس از پایلوت و accounting | `21-commerce-and-accounting-roadmap.md` |
| topology توسعه و مالکیت زیرساخت | `22-local-topology-and-ownership.md` |

یک قاعده نباید در چند فایل مالک داشته باشد. فایل‌های دیگر فقط به آن ارجاع می‌دهند.
