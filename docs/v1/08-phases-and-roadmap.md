# فازها و مسیر پیشرفت

## کاربرد

این فایل تنها مرجع ترتیب اجرای پروژه است. فازهای v1 مستقل از شماره‌گذاری تاریخی هستند. هر فاز نتیجه، کار اصلی، وضعیت و معیار عبور دارد.

## قانون تقدم

فاز بعدی فقط پس از پذیرش فاز فعلی شروع می‌شود. قابلیت خارج از فاز فعال، وارد implementation نمی‌شود؛ ابتدا در [پارکینگ آینده](10-future-and-decisions.md) ثبت می‌شود.

## فازهای اجرایی

| فاز | نتیجه | وضعیت |
|---|---|---|
| ۰. اعتبارسنجی | مسئله، مشتری و مدل قیمت قابل دفاع | برنامه‌ای |
| ۱. پایه پلتفرم | Laravel، tenant، identity پایه، audit و API | پذیرفته‌شده |
| ۲. catalog و media | محصول، variant، visibility و media امن | پذیرفته‌شده |
| ۳. جداسازی app و auth | backend API-only و سه مسیر auth | پذیرفته‌شده با hardening |
| ۴. قرارداد frontend | localization، validation دوطرفه و error contract | پذیرفته‌شده با بررسی مداوم |
| ۵. storefront عمومی | نمایش read-only محصول فعال و SEO پایه | فعال |
| ۶. پنل مالک | ورود، محصول، variant، media و publish | پذیرفته‌شده |
| ۷. onboarding و platform ops | site، recovery، identity کامل، notification و public docs | پذیرفته‌شده |
| ۸. commerce | customer، cart، checkout، order، payment و shipping | فعال |
| ۹. پایلوت | observability، backup، restore، rollback، TLS و release | بعدی |
| ۱۰. رشد | inventory، analytics، AI، theme SDK، plugin و marketplace | پارک‌شده |

## مسیر فعلی

1. storefront عمومی را با catalog API و visibility کامل کن.
2. پذیرش storefront را با tenant isolation و آزمون‌های read-only ثبت کن.
3. onboarding، identity، notification و public API docs را harden کن.
4. فقط پس از انتخاب درگاه، sandbox و سیاست ارسال، commerce را شروع کن.
5. restore drill، rollback و release readiness را برای پایلوت اثبات کن.

## معیار عبور فاز ۵

- محصول فعال برای tenant درست دیده شود.
- محصول غیرفعال دیده نشود.
- tenant دیگر 404 بگیرد.
- UI به Blade یا state محلی جدا از API وابسته نباشد.
- متن UI از translation key بیاید.
- acceptance test واقعی سبز باشد.

## معیار عبور فاز ۷

- site ثبت و recovery را انجام دهد.
- app پیش از user request، `store/info` را اجرا کند.
- identity key و scope درست enforce شود.
- اعلان email و in-app رکورد، status و retry داشته باشد.
- Swagger/OpenAPI از site قابل دسترسی باشد.

## معیار عبور فاز ۸

- قیمت در order snapshot شود.
- عملیات پرداخت idempotent باشد.
- callback امضاشده بررسی شود.
- oversell کنترل شود.
- order state machine و audit کامل باشد.

## معیار عبور فاز ۹

- runbook واقعی و قابل اجرا باشد.
- backup و restore در محیط شبیه production تمرین شود.
- RPO و RTO با proof ثبت شود.
- request ID، log امن و smoke check فعال باشد.
- owner و مسیر escalation مشخص باشد.

## وضعیت اجرایی ۲۰۲۶-۰۸-۱۸

فاز ۵ از نظر قرارداد API و نمایش read-only پذیرفته شده است. فاز ۶ از نظر backend
پذیرفته شده است و پذیرش عملی دامنهٔ پنل در محیط توسعه در T-509 انجام شده است.
فاز ۷ اکنون پذیرفته شده است؛ ثبت فروشگاه از سایت اصلی، recovery، identity،
notification و public API docs در T-512 کامل شد.

مسیر اجرای بعدی:

1. T-514: فعال‌سازی فاز ۸ commerce: customer، cart، checkout، order، payment و shipping.
2. فقط پس از کامل شدن فاز ۸، فاز ۹ پایلوت فعال می‌شود.

پس از عبور گیت T-513، فاز ۸ commerce فعال شد. کار جاری به T-514
برمی‌گردد و روی پیاده‌سازی customer، cart، checkout، order، payment و shipping تمرکز دارد.

## اصلاح وضعیت پس از T-513 و remediation گیت پرداخت

گیت T-513 با proof واقعی عبور کرد. فاز ۸ commerce فعال است، اما پیش از شروع
پیاده‌سازی، remediation گیت پرداخت (T-513A تا T-513F) کامل شد: retry واقعی،
signed URL موقت اجباری، هندل امن payload نامعتبر، idempotency اتمیک و
هم‌راستاسازی مدل PaymentAttempt با Option A (callback_key قطعی).
`T-514` تا پذیرش T-513E تا T-513I به‌عنوان NEXT باقی می‌ماند.
