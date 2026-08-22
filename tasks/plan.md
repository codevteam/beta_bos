# Beta BOS — برنامهٔ اجرایی پایلوت و امنیت

این فایل برنامهٔ جاری است. تسک‌های DONE در `tasks/archive.md` آرشیو شده‌اند و
نباید دوباره اجرا یا بازبینی شوند، مگر با regression، تغییر قرارداد یا یافتهٔ
امنیتی مستند.

## وضعیت فعلی

- مسیر SQLite در تست backend بازنشسته (retired) است؛ PostgreSQL 16 روی
  `beta_bos_test` تنها مسیر رسمی تست است. T-524-D هم‌ترازی CI و مستندات را انجام داد.
- Phase 8 commerce پذیرفته شده است؛ Phase 9 pilot فعال است.
- T-521 فعال است؛ T-522 و T-523 بعدی هستند.
- سرور واقعی، دامنه، برند، درگاه پرداخت، SMS، email و push هنوز انتخاب یا
  provision نشده‌اند. بنابراین deploy واقعی و restore drill عملیاتی فعلاً
  انجام نمی‌شود.
- `.php/php.ini` تنها تغییر محلیِ خارج از scope است. نباید stage، commit یا
  reset شود.

## ترتیب اجرایی

### تقسیم T-521

T-521 به sliceهای کوچک در `tasks/t521-slices.md` تقسیم شده است. وضعیت جاری فقط
`T-521-A` است. عامل نباید هم‌زمان auth، media، CSP، rate limit و browser را
بازبینی کند.

### T-521 — Security review نهایی

مرجع تفصیلی: `docs/v1/19-t521-security-review-plan.md`

1. ابتدا فقط `T-521-A` را اجرا کن: browser و Playwright.
2. sliceهای B تا E قبلاً تحویل شده‌اند؛ آن‌ها را تکرار نکن، مگر regression
   قابل بازتولید وجود داشته باشد.
3. پس از موفقیت A، فقط `T-521-F` را اجرا کن: closeout و proof نهایی.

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

## وضعیت تکمیلی T-521 و محیط تست

- Playwright اکنون `11 passed, 0 failed, 0 skipped` است.
- T-521-A تا T-521-E انجام شده‌اند. وضعیت جاری فقط T-521-F است.
- T-521-F به‌دلیل اجبار SQLite in-memory در `backend/phpunit.xml` و خطاهای
  transaction nesting در full backend suite مسدود است.
- runtime واقعی پروژه PostgreSQL 16 و Redis 7 است؛ SQLite runtime نیست.
- T-524-A DONE است: PostgreSQL test DB provisioning، safety checks و runtime proof (0 PDO errors). T-524-B PROPOSED: migrate full suite.
  منتقل کند.
- Unit testهای واقعی باید بدون database بمانند. Feature/Integration testها
  باید روی دیتابیس جداگانهٔ `beta_bos_test` اجرا شوند.
- T-522 تا رفع blocker محیط تست و closeout معتبر T-521 اجرا نمی‌شود.

## پیشنهادهای پس از T-523

- F-001 — اتصال logging و alert عملیاتی
- F-002 — commerce hardening و reconciliation
- F-003 — accounting discovery و ledger design

این موارد تا ثبت تصمیم و عبور gate، ACTIVE نمی‌شوند.
