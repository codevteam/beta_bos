# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**Status:** T-524-A DONE / T-524-B DONE / T-524-C DONE / T-524-D DONE — PostgreSQL is the single official backend test path
**Owner:** backend test infrastructure
**Prerequisite:** None (can run independently)
**Depends on:** T-521-F (retired — SQLite is no longer an active blocker)

## Slices

| Slice | Status | Description |
|---|---|---|
| T-524-A | DONE | PostgreSQL test DB provisioning, safety checks, env validation |
| T-524-B | DONE | Test-only domain config in phpunit.pgsql.xml |
| T-524-C | DONE | Fix audit log subject_id type mismatch |
| T-524-D | DONE | CI + docs aligned to PostgreSQL-only; SQLite retired as official path |

## T-524-A — PostgreSQL Test Environment Provisioning

Provisioned `beta_bos_test` database, safety checks in TestCase.php,
EnvironmentValidationTest, setup-test-db.sh, phpunit.pgsql.xml.

## T-524-B — Test-Only Domain Configuration

Root cause: When `APP_ENV=testing`, Laravel loads `.env.testing` instead of
`.env`. The test environment was missing `PLATFORM_BASE_DOMAIN` and related
tenancy config, causing all tenant-dependent routes to return 404.

Added non-secret, deterministic test values to `phpunit.pgsql.xml`.

## T-524-C — Fix Audit Log Subject ID

Root cause: `SettingsController` passed composite string `"390:contact_email"`
as `subject_id` to `audit_logs` bigint column. SQLite accepted silently;
PostgreSQL rejected it.

Fix: Changed `$membership->tenant_id.':'.$setting->key` to `$membership->tenant_id`.
The setting key is already preserved in the `after_json` metadata field.

Added 4 regression tests:
- `test_setting_update_writes_numeric_subject_id`
- `test_setting_key_preserved_in_audit_metadata`
- `test_audit_log_entry_is_tenant_scoped`
- `test_audit_metadata_excludes_secrets_and_credentials`

## Runtime proof

### Final result (PostgreSQL)

```
Command: APP_ENV=testing DB_CONNECTION=pgsql ... phpunit --configuration phpunit.pgsql.xml
Tests: 548, Assertions: 2403, Failures: 0, Errors: 0
Time: 00:42.473
```

### Comparison across T-524 slices

| Metric | SQLite (baseline) | After T-524-A | After T-524-B | After T-524-C |
|---|---|---|---|---|
| Tests | 542 | 544 | 544 | **548** |
| Assertions | 238 | 1143 | 2382 | **2403** |
| Passed | 82 | 295 | 543 | **548** |
| Failures | 38 | 235 | 1 | **0** |
| Errors | 422 | 14 | 0 | **0** |

### Safety checks verified

- Blocks SQLite driver: ✅
- Blocks `beta_bos` database: ✅
- Blocks production env: ✅
- Blocks non-beta_bos_test database: ✅

### Other verification

- Pint: 276 files, 0 violations ✅
- Frontend builds: 4/4 successful ✅
- Playwright: 11/11 green ✅
- git diff --check: clean ✅
- `.env.testing` not committed: ✅ (in `.gitignore`)

## T-524-D — PostgreSQL-Only Alignment (retired SQLite path)

Goal: make PostgreSQL the single official backend test path. SQLite is no
longer an accepted backend test database and is treated as a retired legacy path.

Changes:

- CI `backend` job now runs PostgreSQL 16 (service container), provisions
  `beta_bos_test` via `scripts/setup-test-db.sh`, and runs
  `php artisan test --configuration phpunit.pgsql.xml`. It never connects to
  `beta_bos` (the script and `tests/TestCase.php` refuse it). Credentials come
  from GitHub Actions secrets; no password is committed.
- `backend/phpunit.xml` (the default PHPUnit config) no longer forces SQLite:
  it now targets PostgreSQL `beta_bos_test`, identical in policy to
  `phpunit.pgsql.xml`. There is no accidental SQLite fallback.
- `scripts/test-config.test.mjs` validates the config policy: official command
  selects PostgreSQL, database is exactly `beta_bos_test`, production and
  `beta_bos` are rejected, and CI does not fall back to SQLite.

Result: all official commands and CI use PostgreSQL. The former SQLite
failures (422 errors) are reported as a retired legacy path, not an active
project blocker.

Official test command:

```text
php artisan test --configuration phpunit.pgsql.xml
```
