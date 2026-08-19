# Beta BOS — برنامهٔ اجرایی پایلوت و امنیت

این فایل برنامهٔ جاری است. تسک‌های DONE در `tasks/archive.md` آرشیو شده‌اند و
نباید دوباره اجرا یا بازبینی شوند، مگر با regression، تغییر قرارداد یا یافتهٔ
امنیتی مستند.

## وضعیت فعلی

- Phase 8 commerce پذیرفته شده است؛ Phase 9 pilot فعال است.
- T-521 فعال است؛ T-522 و T-523 بعدی هستند.
- سرور واقعی، دامنه، برند، درگاه پرداخت، SMS، email و push هنوز انتخاب یا
  provision نشده‌اند. بنابراین deploy واقعی و restore drill عملیاتی فعلاً
  انجام نمی‌شود.
- `.php/php.ini` تنها تغییر محلیِ خارج از scope است. نباید stage، commit یا
  reset شود.

## ترتیب اجرایی

### T-521 — Security review نهایی

مرجع تفصیلی: `docs/v1/19-t521-security-review-plan.md`

1. inventory و boundaryهای auth، CORS، CSP، session، API key و media bridge را
   ثبت کن.
2. auth و tenant isolation را با تست regression بررسی کن.
3. browser security headers، CORS preflight، CSRF، cookie و rate limit را تست
   کن.
4. media bridge را برای path traversal، signed URL، replay، tenant crossing و
   credential leakage بررسی کن.
5. dependency، workflow و secret boundary را audit کن.
6. هر نقص را با severity، reproduction، impact و fix ثبت کن.
7. focused test، suite کامل، Pint، build و security scan را با خروجی واقعی
   اجرا کن؛ سپس فقط فایل‌های T-521 را commit و push کن.

### T-522 — Pilot tenant setup

پس از T-521 و با تصمیم‌های مالک محصول اجرا شود:

- tenant، دامنهٔ آزمایشی، دادهٔ seed، media storage و bridge را provision کن.
- سناریوی registration تا customer order را اجرا کن.
- تست‌های خودکار acceptance/browser smoke را بساز.
- تست دستی مالک: ظاهر واقعی موبایل/دسکتاپ، DNS/TLS، ورود، ایمیل، SMS، push و
  payment sandbox.

### T-523 — Production restore drill

فقط پس از وجود target عملیاتی، backup storage، owner و زمان‌بندی اجرا شود.

- PostgreSQL، Redis و media را restore کن.
- RPO/RTO واقعی را اندازه بگیر.
- دادهٔ tenant دیگر، secret و path خصوصی را بررسی کن.
- owner sign-off و نتیجهٔ drill را ثبت کن.

## تست خودکار و دستی

عامل توسعه باید برای رفتارهای قابل تکرار، component/browser smoke و E2E را
خودکار کند: auth، tenant isolation، loading/error/empty/404، mobile navigation،
keyboard focus، ترجمه، no-console-error، upload/finalize، cart/checkout/order،
callback idempotency و media bridge. اگر framework تست موجود نیست، ابتدا از
اسکریپت یا ابزار موجود استفاده کند و framework جدید را بدون تأیید اضافه نکند.

تست‌هایی که به سرویس یا دستگاه واقعی وابسته‌اند دستی هستند و مالک محصول اجرا
می‌کند: ظاهر responsive، DNS/TLS، deliverability ایمیل، دریافت SMS، push روی
دستگاه، sandbox درگاه، failover provider و restore روی target واقعی.

## ریسک‌ها و اقدام

| ریسک | اقدام | gate |
|---|---|---|
| فاصلهٔ repository و production | T-522/T-523 با target واقعی و sign-off | قبل از launch |
| logging ناقص | F-001: central sink، alert، retention و runbook | قبل از pilot sign-off |
| انتخاب نشدن providerها | تصمیم‌های سند 20 را تکمیل کن؛ secret را در chat نفرست | قبل از integration |
| ضعف browser E2E | تست‌های خودکار T-521/T-522 + checklist دستی مالک | قبل از pilot |
| commerce reconciliation | F-002 برای refund، settlement، inventory و audit | بعد از pilot |
| accounting کامل | F-003 discovery و double-entry design | پس از تثبیت commerce |

## پیشنهادهای پس از T-523

- F-001 — اتصال logging و alert عملیاتی
- F-002 — commerce hardening و reconciliation
- F-003 — accounting discovery و ledger design

این موارد تا ثبت تصمیم و عبور gate، ACTIVE نمی‌شوند.
