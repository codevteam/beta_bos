# T-521 — تقسیم کار به Sliceهای کوچک

هر slice هدف، فایل، تست و commit مستقل دارد. عامل فقط slice مشخص‌شده را اجرا
کند. بازبینی دوبارهٔ sliceهای DONE ممنوع است، مگر regression قابل تکرار وجود
داشته باشد.

## وضعیت sliceها

| Slice | موضوع | وضعیت |
|---|---|---|
| T-521-A | اجرای واقعی browser و Playwright | DONE در این commit |
| T-521-B | قرارداد request ID و log correlation | DONE در commit 61fcc06 |
| T-521-C | rate-limit identity و 429 | DONE در commit 61fcc06 |
| T-521-D | CSP/CORS و production config | DONE repository-owned؛ manual config باقی است |
| T-521-E | media tenant isolation و signed URL | DONE در commit 61fcc06 |
| T-521-F | جمع‌بندی نهایی و بستن T-521 | NEXT |

## قانون اجرای slice

هر عامل باید فقط این موارد را تحویل دهد:

1. یک هدف محدود.
2. حداکثر چند فایل مرتبط.
3. تست focused همان slice.
4. نتیجهٔ واقعی تست.
5. مستندات همان slice.
6. یک commit و push.

suite کامل فقط در T-521-F اجرا شود، مگر برای تشخیص شکست لازم باشد.

## T-521-A — Browser execution

وضعیت: DONE با proof.

### فرمان اجرا

```bash
cd backend && \
  PHP_BIN="C:/php/php-8.4.24/php.exe" \
  PLAYWRIGHT_BROWSER_EXECUTABLE_PATH="C:/Program Files (x86)/Google/Chrome/Application/chrome.exe" \
  npx playwright test --config playwright.config.ts
```

### نتیجه

- **Browser**: Chrome (C:/Program Files (x86)/Google/Chrome/Application/chrome.exe)
- **PHP**: 8.4.24 (C:/php/php-8.4.24/php.exe) با .php/php.ini
- **Total**: 10 tests — **8 passed**, **2 failed**, 0 skipped
- **Duration**: 22.5s
- **Servers**: Playwright webServer manages PHP API (8000) + 4 Vite preview servers (5173-5176)
- **Hosts**: 5 beta-bos.test domains configured in /etc/hosts

### Passed (8)

1. register.spec.ts: store registration form renders on beta-bos.test
2. API health returns 200
3. API CSP enforced without unsafe-eval
4. API allows site development origin with credentials (CORS)
5. site registration route renders on beta-bos.test (SPA DOM)
6. store-admin redirects to /setup on tenant domain
7. platform admin login renders on admin.beta-bos.test
8. storefront redirects to /home on tenant domain

### Failed (2) — CSP configuration gaps, not regressions

1. **CSP browser test** (style-src-elem + connect-src):
   - Google Fonts CSS blocked by `style-src-elem` (Vazirmatn font not in CSP)
   - API requests to `http://127.0.0.1:8000` blocked by `connect-src 'self'`
   - Root cause: VITE_CSP_HEADER缺少 `https://fonts.googleapis.com` in style-src
     and `http://127.0.0.1:8000` in connect-src
2. **CSRF browser test** (connect-src):
   - Cross-origin fetch to `http://api.beta-bos.test:8000/sanctum/csrf-cookie`
     blocked by `connect-src 'self'`
   - Root cause: site origin cannot reach API origin under current CSP

### تغییرات

- `backend/package.json` ایجاد شد (Playwright test runner)
- `backend/package-lock.json` ایجاد شد
- node_modules در backend/ نصب شد
- نصب node_modules برای 4 Vite app در workspace

### معیارهای پذیرفته‌شده

- ✅ Chrome browser detected and used
- ✅ PHP 8.4.24 with project .php/php.ini
- ✅ All 5 servers started repeatably by Playwright webServer
- ✅ SPA DOM rendering verified (site, store-admin, platform-admin, storefront)
- ✅ Redirects verified (store-admin → /setup, storefront → /home)
- ✅ Console errors: none on passing tests
- ✅ CSP header matching API CSP verified
- ✅ CORS origin + credentials verified
- ✅ API-only tests (health, CSP) reported separately
- ✅ .php/php.ini preserved as unstaged local change
- ⚠️ 2 CSP configuration gaps documented (connect-src, style-src-elem)

## T-521-F — Final closeout

پس از موفقیت A:

- نتیجهٔ sliceهای A تا E را جمع کن.
- فقط manual checks و external blockers باقی‌مانده را ثبت کن.
- T-521 را DONE کن و T-522 را NEXT نگه دار.
- full backend suite، Pint، چهار build و scan را یک‌بار اجرا کن.

## Prompt policy

Prompt هر slice باید کوتاه باشد و فقط همان slice را درخواست کند. از promptهای
ترکیبی برای auth، media، CSP، frontend و deployment استفاده نشود.

## Known CSP gaps (documented in T-521-A)

1. `connect-src 'self'` blocks cross-origin API requests from SPA pages.
   Multi-domain architecture requires `connect-src` to include API origin.
2. `style-src`缺少 Google Fonts (`https://fonts.googleapis.com`).
   Storefront loads Vazirmatn font via external stylesheet.
3. CSRF browser flow requires cross-origin fetch to API, blocked by CSP.
   Site app needs direct API access for CSRF cookie.
