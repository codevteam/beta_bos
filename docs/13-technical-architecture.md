# جهت‌گیری معماری فنی

## پیشنهاد اجرایی برای MVP

یک **modular monolith API-first** با یک storefront استاندارد: سریع‌تر برای عرضه، ساده‌تر برای پشتیبانی و قابل‌استخراج در آینده.

## پشتهٔ فنی انتخاب‌شده

> در گام پایه نهایی شد. جزئیات و تصمیمات اجرایی در `18-decisions.md` (D-008 تا D-015) و مشخصات فنی در `19-foundation-design.md`.

- **زبان/فریم‌ورک:** PHP 8.4.24 + Laravel 12
- **پایگاه داده:** PostgreSQL 16 (با tenant_id و RLS آینده)
- **Cache/Queue:** Redis 7
- **Auth:** Laravel Sanctum (token) + OTP موبایل با adapter
- **پنل:** Vue 3 + TypeScript + Vite
- **Object storage:** سازگار با S3 و قابل میزبانی در ایران
- **استقرار:** کانتینری روی VPS/cloud داخلی، reverse proxy مسئول TLS

انتخاب‌های زیرساختی نهایی شدند و دیگر در دستهٔ «تصمیم‌هایی که فعلاً نمی‌گیریم» نیستند.

## اجزای منطقی

- Backend: دامنه‌های ماژولار Commerce Core و API نسخه‌دار.
- Admin: پنل عملیاتی چندمستاجری.
- Storefront: قالب واکنش‌گرا با قرارداد API پایدار.
- Database: relational database با migration و backup.
- Object storage: تصاویر و رسانه جدا از DB.
- Queue: اعلان، پردازش تصویر، کارهای غیرهم‌زمان و webhook.
- Observability: audit log پایه موجود است؛ request ID، error handler امن، لاگ ساخت‌یافته و error tracking طبق `24-code-review-actions.md` پیش از پایلوت تکمیل می‌شوند.

## تصمیم‌هایی که فعلاً نمی‌گیریم

موتور جست‌وجو، error tracking provider، RLS، storage provider نهایی و روش دقیق deployment با توجه به توان تیم، بودجه و نیاز پایلوت مشخص می‌شوند. زبان و فریم‌ورک از قبل انتخاب شده‌اند.

## الزامات غیرعملکردی MVP

- HTTPS، هش امن رمز، کنترل دسترسی و محافظت از secretها.
- پشتیبان‌گیری و آزمون restore.
- صحت پرداخت با callback قابل‌تکرار و idempotency.
- دسترس‌پذیری مناسب موبایل و سرعت قابل‌قبول صفحات فروشگاه.
- ثبت رخداد برای تغییرات حساس مانند قیمت، سفارش و تنظیمات پرداخت.
