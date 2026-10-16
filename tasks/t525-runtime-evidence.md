# T-525 runtime evidence

## کاربرد

این فایل evidence runtime برای بازتولید store1 و panel را ثبت می‌کند.

## P2 — مسیرهای root API به Vite نمی‌روند

وضعیت: اصلاح‌شده در source و verification runtime کامل است.

مسیرهای `/api` و `/sanctum` بدون trailing slash در `store1.test` و
`panel.store1.test` نباید به Vite برسند.

علت قبلی: Caddy فقط `/api/*` و `/sanctum/*` را به API مرکزی route می‌کرد. Vite
در container به target داخلی نامعتبر `127.0.0.1:8000` وصل می‌شد و پاسخ ۵۰۰ می‌داد.

کنترل: Caddy برای هر دو مسیر root handler صریح به `api:8000` دارد. test
`scripts/domain-routing.test.mjs` این قرارداد را بررسی می‌کند.

Verification runtime در ۲۰۲۶-۰۹-۰۴:

- `store1.test/api` پاسخ ۴۰۴ داد.
- `store1.test/sanctum` پاسخ ۴۰۴ داد.
- `panel.store1.test/api` پاسخ ۴۰۴ داد.
- `panel.store1.test/sanctum` پاسخ ۴۰۴ داد.

این پاسخ‌ها از API مرکزی آمدند. پاسخ ۵۰۰ Vite و خطای
`connect ECONNREFUSED 127.0.0.1:8000` تکرار نشد.

اثبات runtime browser در `test-results/t525-browser/` ساخته می‌شود. artifact
حاوی trace، screenshot، console، network و performance entry برای storefront و
store-admin است و در Git ثبت نمی‌شود.

اگر Playwright headless-shell نصب نباشد، اجرای capture می‌تواند مسیر Chrome یا
Chromium نصب‌شده را با `T525_BROWSER_EXECUTABLE` دریافت کند. این متغیر فقط برای
همان process است.

برای اجرای محلی browser evidence:

```text
set T525_BROWSER_EXECUTABLE=<path-to-chrome-or-chromium>
node scripts/capture-t525-browser-evidence.mjs
```

میزبان اجرای ۲۰۲۶-۰۹-۰۴ Chrome Playwright و Edge headless را launch نکرد.
هر دو process بدون page capture متوقف شدند. directoryهای خالی در
`test-results/t525-browser/` proof نیستند. این محدودیت فقط ابزار browser این
میزبان است و به سرویس‌های Docker مربوط نیست.
