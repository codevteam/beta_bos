# مرورگر Playwright

این آزمون‌ها از دامنه‌های محلی `beta-bos.test` استفاده می‌کنند. فایل hosts باید
پنج دامنهٔ ثبت‌شده در `docs/v1/13-dev-environments-and-domains.md` را به
`127.0.0.1` وصل کند.

پیش‌فرض محلی این است: `PHP_BIN=php` از PATH، Chrome سیستم در صورت وجود، و
`npx vite` برای preview چهار برنامه. برای PHP خارج از PATH، مقدار `PHP_BIN` را
تنظیم کن. برای انتخاب مرورگر، `PLAYWRIGHT_BROWSER_CHANNEL=chrome` یا
`PLAYWRIGHT_BROWSER_CHANNEL=msedge` را تنظیم کن. مسیر صریح مرورگر با
`PLAYWRIGHT_BROWSER_EXECUTABLE_PATH` پشتیبانی می‌شود.

`PLAYWRIGHT_REUSE_EXISTING_SERVER` به‌صورت پیش‌فرض `false` است تا یک server
باقی‌مانده، نتایج CSP، CORS یا CSRF را آلوده نکند. فقط برای stackی که خودت
از قبل بررسی کرده‌ای، مقدار آن را `true` قرار بده.

فرمان نمونه در PowerShell:

```powershell
$env:PHP_BIN = 'C:\php\php-8.4.24\php.exe'
$env:PLAYWRIGHT_BROWSER_CHANNEL = 'chrome'
npx playwright test --config playwright.config.ts
```

مقادیر پیش‌فرض پورت‌ها: API `8000`، store-admin `5173`، site `5174`،
storefront `5175` و platform-admin `5176` هستند. برای محیط متفاوت، متغیرهای
`PLAYWRIGHT_API_PORT` و `PLAYWRIGHT_*_PORT` را تنظیم کن.
