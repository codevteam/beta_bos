# معماری و قراردادهای فنی

## کاربرد

این فایل ساختار فنی، مرز برنامه‌ها، API، پشته و تصمیم‌های معماری را مشخص می‌کند.

## تصمیم معماری

Beta BOS یک modular monolith API-first است. backend منطق دامنه را ارائه می‌کند. frontendها مستقل build و release می‌شوند.

## اجزا

| جزء | مسئولیت |
|---|---|
| `backend` | API، tenant، auth، identity، فایل، audit، delivery و منطق دامنه |
| `apps/site` | marketing، ثبت فروشگاه، recovery و docs عمومی |
| `apps/platform-admin` | مدیریت کل پلتفرم |
| `apps/store-admin` | مدیریت فروشگاه و staff |
| `apps/storefront` | تجربه مشتری و catalog عمومی |

هیچ appای برای کار اصلی به Blade یا session-local state مستقل از API وابسته نیست. same-domain مجاز است؛ قرارداد ارتباط API-only باقی می‌ماند.

## پشته قطعی

- PHP `8.4.24`
- Laravel `12`
- PostgreSQL `16`
- Redis `7`
- Vue 3، TypeScript و Vite
- Sanctum با policy جدا برای platform، store و customer
- PHPUnit و Pint
- storage سازگار با S3 یا object storage داخلی
- استقرار کانتینری روی VPS یا cloud داخلی با reverse proxy و TLS

## API

- مسیر پایدار با `/api/v1` منتشر می‌شود.
- تغییر ناسازگار نسخه جدید می‌خواهد.
- auth، tenant permission و capability در هر درخواست بررسی می‌شوند.
- عملیات حساس order و payment باید idempotent باشند.
- pagination، filter و sort قرارداد استاندارد دارند.
- rate limit، audit، scope کلید، webhook امضاشده و sandbox پیش‌نیاز API عمومی هستند.

## bootstrap فروشگاه

1. app مقدار `slug` و credential محدودشده را دریافت می‌کند.
2. app قبل از درخواست user-bound، `store/info` را صدا می‌زند.
3. backend کلید را با tenant تشخیص‌داده‌شده تطبیق می‌دهد.
4. درخواست user-bound به app-auth و session auth نیاز دارد.

secret واقعی نباید در bundle یا پاسخ عمومی قرار گیرد. کلید باید scoped، قابل revoke و قابل rotation باشد.

## مستندات API

Swagger/OpenAPI مرجع انتشار API عمومی است. `apps/site` باید ورودی عمومی docs و Swagger UI داشته باشد.

