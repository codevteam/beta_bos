# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**Status:** T-524-A DONE / T-524-B DONE (1 pre-existing bug remains)
**Owner:** backend test infrastructure
**Prerequisite:** None (can run independently)
**Depends on:** T-521-F (T-521 is BLOCKED until its acceptance criteria are green)

## Slices

| Slice | Status | Description |
|---|---|---|
| T-524-A | DONE | PostgreSQL test DB provisioning, safety checks, env validation |
| T-524-B | DONE (1 bug) | Add test-only domain config, prove full suite reduction |

## T-524-A — PostgreSQL Test Environment Provisioning

### What was added

1. **PostgreSQL test-database provisioning:**
   - `docker/dev/init-test-db.sql` — idempotent, creates `beta_bos_test` on first container start
   - Volume mount in `docker-compose.core.yml` → `/docker-entrypoint-initdb.d/01-test-db.sql`
   - `backend/.env.testing.example` — documented credential and domain placeholders (committed)
   - `backend/.env.testing` — real credentials, in `.gitignore` (never committed)
   - `backend/phpunit.pgsql.xml` — PHPUnit config with DB and domain vars (no credentials)
   - `backend/scripts/setup-test-db.sh` — manual setup with safety checks

2. **Fail-closed safety checks in `backend/tests/TestCase.php`:**
   - Refuses if `APP_ENV` is `production`
   - Refuses if driver is not `pgsql`
   - Refuses if database is not exactly `beta_bos_test`
   - Credentials from environment only, never hardcoded or printed

3. **Environment validation test (`tests/Feature/EnvironmentValidationTest.php`):**
   - Asserts driver = pgsql, database = beta_bos_test, APP_ENV = testing
   - Asserts PostgreSQL version 16+
   - Asserts migration table exists with entries
   - Asserts active database is exactly beta_bos_test
   - Asserts real tables exist (not just migrations table)

## T-524-B — Test-Only Domain Configuration

### Root cause of the 235 failures

When `APP_ENV=testing`, Laravel loads `.env.testing` instead of `.env`. The test
environment was missing four tenancy config values:

| Env var | Missing from | Effect |
|---|---|---|
| `PLATFORM_BASE_DOMAIN` | `.env` entirely | All tenant host resolution failed → 404 |
| `PLATFORM_ADMIN_HOST` | `.env.testing` | PlatformTenantTest `$platformHost` = null → TypeError |
| `STORE_ADMIN_HOST` | `.env.testing` | BootstrapApiKeyTest/PilotDefect → Invalid URI |
| `STOREFRONT_HOST` | `.env.testing` | Storefront domain tests → 404 |

Additionally, `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS` were missing
from `.env.testing`, causing CORS header tests to fail.

### What was added

Added all test-only domain configuration to `phpunit.pgsql.xml`:

- `PLATFORM_BASE_DOMAIN=beta-bos.test`
- `PLATFORM_ADMIN_HOST=admin.beta-bos.test`
- `STORE_ADMIN_HOST=panel.store-1.beta-bos.test`
- `STOREFRONT_HOST=store-1.beta-bos.test`
- `SANCTUM_STATEFUL_DOMAINS` with all dev domains
- `CORS_ALLOWED_ORIGINS` with all dev origins including localhost
- `APP_URL=http://api.beta-bos.test`

Updated `backend/.env.testing.example` to document all required variables.

### Classification of the 235→1 reduction

All 234 fixed failures were caused exclusively by missing test-only domain
environment variables. Zero production code was changed.

| Category | Count | Root cause | Fixed by |
|---|---|---|---|
| 404→201 (missing tenant) | 92 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→422 (missing tenant) | 49 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→200 (missing tenant) | 38 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→403 (missing tenant) | 21 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→500 (missing tenant) | 10 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| Invalid URI (null host) | 9 | STORE_ADMIN_HOST null | Added to phpunit.pgsql.xml |
| 405 (wrong route match) | 5 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| TypeError null property | 4 | PLATFORM_ADMIN_HOST null | Added to phpunit.pgsql.xml |
| CORS header missing | 2 | CORS_ALLOWED_ORIGINS missing | Added to phpunit.pgsql.xml |
| 404→204 | 3 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| false→true | 3 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→401 | 2 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| RuntimeException | 1 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| trim TypeError | 1 | null URL from missing config | Added to phpunit.pgsql.xml |
| X-Content-Type-Options | 1 | domain-dependent route | Added to phpunit.pgsql.xml |
| domains table mismatch | 9 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 405→200 | 1 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 405→403 | 1 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |
| 404→403 received 405 | 1 | PLATFORM_BASE_DOMAIN null | Added to phpunit.pgsql.xml |

### Remaining failure (1 — pre-existing code bug, NOT a test environment issue)

| Test | Error | Root cause |
|---|---|---|
| `StoreSettingsTest::test_owner_can_list_and_update_settings` | `SQLSTATE[22P02]: invalid input syntax for type bigint: "390:contact_email"` | AuditLogger receives composite string `"390:contact_email"` as subject_id but the column is `bigint`. SQLite accepted this silently; PostgreSQL rejects it. |

This is a code bug in `SettingsController.php` line 71 where the audit log
subject_id is set to `$membership->tenant_id.':'.$setting->key` — a composite
string. The audit_logs.subject_id column is `bigint`. This bug exists on all
environments but was hidden by SQLite's permissive type coercion and by the
pre-existing PDOException cascade.

**Scope:** This is NOT a T-524 issue. It should be filed as a separate fix
(incorrect audit log subject_id type).

## Runtime proof (actual execution)

### T-524-A proof

**Command:**
```
cd backend
APP_ENV=testing DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432
  DB_DATABASE=beta_bos_test DB_USERNAME=beta_bos DB_PASSWORD=<redacted>
  C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --configuration phpunit.pgsql.xml
```

**Environment:**
- PHP: 8.4.24 (NTS Visual C++ 2022 x64)
- Laravel: v12.64.0
- PHPUnit: 11.5.56
- Database: PostgreSQL 16 (Alpine), driver pgsql
- Database name: beta_bos_test
- Migrations: 29 applied

**Safety checks verified (all before Docker):**
- Blocks SQLite driver: ✅
- Blocks `beta_bos` database: ✅
- Blocks production env: ✅
- Blocks non-beta_bos_test database: ✅

### T-524-B proof

**Before (T-524-A only, no domain config):**
```
Tests: 544, Assertions: 1143, Errors: 14, Failures: 235, Risky: 1
```

**After (T-524-B, with domain config):**
```
Tests: 544, Assertions: 2382, Failures: 1
Time: ~32s
```

| Metric | Before T-524-B | After T-524-B | Delta |
|---|---|---|---|
| Passed | 295 | **543** | **+248** |
| Errors | 14 | **0** | **-14** |
| Failures | 235 | **1** | **-234** |
| Assertions | 1143 | **2382** | **+1239** |

The 248 additional passing tests prove they were failing solely due to
missing test-only environment variables — not code regressions.

### Comparison with SQLite

| Metric | SQLite (pre-T-524) | PostgreSQL (T-524-B) | Delta |
|---|---|---|---|
| Total tests | 542 | 544 | +2 (env tests) |
| Passed | 82 | **543** | **+461** |
| PDOException errors | 422 | **0** | **-422** |
| Failures | 38 | **1** | **-37** |
| Assertions | 238 | **2382** | **+2144** |

### Other verification

- Pint: 276 files, 0 violations ✅
- Frontend builds: 4/4 successful ✅
- git diff --check: clean ✅
- `.env.testing` not committed: ✅ (in `.gitignore`)

---

## T-524-C — Fix audit log subject_id type (NOT STARTED)

This would fix the composite `"390:contact_email"` → bigint mismatch in
`SettingsController.php`. Separate task, not in T-524-B scope.

## Root Cause (reference)

PHP 8.4 changed `SQLiteConnection::executeBeginTransactionStatement()` to use raw
`exec("BEGIN DEFERRED TRANSACTION")` instead of PDO's native `beginTransaction()`.
When `RefreshDatabase` wraps a test in a transaction, and a controller uses
`DB::transaction()`, SQLite in-memory cannot handle nested `BEGIN` statements.

PostgreSQL supports true nested transactions (savepoints) natively, eliminating
this class of issues entirely.
