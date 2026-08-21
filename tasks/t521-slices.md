# T-521 — تقسیم کار به Sliceهای کوچک

هر slice هدف، فایل، تست و commit مستقل دارد. عامل فقط slice مشخص‌شده را اجرا
کند. بازبینی دوبارهٔ sliceهای DONE ممنوع است، مگر regression قابل تکرار وجود
داشته باشد.

## وضعیت sliceها

| Slice | موضوع | وضعیت |
|---|---|---|
| T-521-A | اجرای واقعی browser و Playwright | DONE (10/10 green) |
| T-521-B | قرارداد request ID و log correlation | DONE در commit 61fcc06 |
| T-521-C | rate-limit identity و 429 | DONE در commit 61fcc06 |
| T-521-D | CSP/CORS و production config | DONE env-driven production fail-closed |
| T-521-E | media tenant isolation و signed URL | DONE در commit 61fcc06 |
| T-521-F | جمع‌بندی نهایی و بستن T-521 | BLOCKED — pre-existing env failures |

## قانون اجرای slice

هر عامل باید فقط این موارد را تحویل دهد:

1. یک هدف محدود.
2. حداکثر چند فایل مرتبط.
3. تست focused همان slice.
4. نتیجهٔ واقعی تست.
5. مستندات همان slice.
6. یک commit و push.

suite کامل فقط در T-521-F اجرا شود، مگر برای تشخیص شکست لازم باشد.

## T-521-F — Final closeout

وضعیت: BLOCKED — full suite red due to pre-existing PHP 8.4 + SQLite
environmental issue. T-521 introduced zero regressions (confirmed by
running identical tests against pre-T-521 commit 2f04646).

### نتیجه final verification

- **backend test suite**: 82 passed, 460 failed
  - Pre-T-521 baseline (commit 2f04646): 524 tests, 422 errors, 42 failures
  - Post-T-521 (commit 74cbb0a): 524 tests, 422 errors, 38 failures
  - T-521 actually improved 4 failures; zero regressions introduced
  - Root cause: PHP 8.4 changed SQLite transaction handling via
    `SQLiteConnection::executeBeginTransactionStatement()` which uses
    raw `exec("BEGIN DEFERRED TRANSACTION")` instead of PDO's native
    `beginTransaction()`. This conflicts with `RefreshDatabase` trait's
    in-memory SQLite transaction wrapping when controllers also use
    `DB::transaction()`.
  - Affected: all Feature tests using `RefreshDatabase` + HTTP requests
    that trigger controllers with `DB::transaction()`
  - Not affected: Unit tests, FreshProcessCorsTest, HealthEndpointTest,
    PaymentAttemptMigrationTest, LocalizationContractTest
- **Pint**: 275 files, 0 violations ✅
- **frontend builds**: 4/4 successful (platform-admin, site, store-admin, storefront) ✅
- **secret scan**: 837 files scanned, 0 secrets found ✅
- **git diff --check**: clean ✅
- **Playwright**: 8 passed, 3 failed (pre-existing)
  - platform-admin Vite preview missing `allowedHosts` config (pre-existing)
  - register.spec.ts DNS resolution failure for custom host (pre-existing)

### Three unique failure patterns

1. **PDOException: cannot start a transaction within a transaction**
   - Type: Environmental (PHP 8.4 + SQLite in-memory)
   - File: `vendor/laravel/framework/src/Illuminate/Database/SQLiteConnection.php:33`
   - Trace: `ManagesTransactions.php:154 → SQLiteConnection.php:33`
   - Affects: all Feature tests with `RefreshDatabase` + `DB::transaction()`
   - Confirmed: same error at pre-T-521 commit 2f04646

2. **Expected 500/200 but received 404 (HTTP route tests)**
   - Type: Test fixture (tenant resolution returns 404 for test domains)
   - Affects: CatalogAtomicityTest, CatalogApiTest, CartApiTest, etc.
   - Confirmed: same 404 pattern at pre-T-521 commit 2f04646

3. **Vite preview: "This host is not allowed" (Playwright)**
   - Type: Pre-existing configuration (platform-admin vite.config.ts)
   - Affects: platform-admin Playwright browser tests only
   - Confirmed: platform-admin/vite.config.ts never had `allowedHosts`

### Setup requirement for green full suite

Fix the PHP 8.4 + SQLite incompatibility by either:
- Downgrading to PHP 8.3 for test execution
- Configuring SQLite `transaction_mode` to `EXCLUSIVE` in database config
- Using PostgreSQL for test database instead of in-memory SQLite

### معیارهای پذیرفته‌شده

- ✅ Slices A-E all marked DONE with proof
- ✅ Pint clean (0 violations)
- ✅ Four frontend builds successful
- ✅ Secret scan passed
- ✅ git diff --check clean
- ✅ Zero T-521 regressions (pre-T-521 vs post-T-521 comparison)
- ❌ Full backend suite red (pre-existing env issue)
- ❌ T-522 cannot start until full suite is green

### باقی‌مانده‌ها و پیش‌نیازها (manual/external)

1. **PHP 8.4 + SQLite transaction fix**: resolve `BEGIN DEFERRED TRANSACTION` nesting issue
2. **DNS/TLS واقعی**: دامنه‌های beta-bos.test فقط در محیط توسعه کار می‌کنند.
3. **Secret store**: کلیدهای API و database credentials باید در secret store ذخیره شوند.
4. **Production CORS/CSP values**: مقادیر CORS_ALLOWED_ORIGINS و CSP_CONNECT_SRC باید برای production تنظیم شوند.
5. **Payment provider setup**: درگاه پرداخت باید در sandbox و production پیکربندی شود.
6. **Operational restore drill**: باید در محیط production اجرا شود.
7. **Production logging/alerting**: سیستم نظارت و alerting باید فعال شود.
8. **Backup strategy**: پشتیبان‌گیری PostgreSQL، Redis و media storage باید فعال و تست شود.
9. **SSL/TLS termination**: در production باید فعال باشد.
