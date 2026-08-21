# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**Status:** T-524-A DONE / T-524-B DONE / T-524-C DONE — PostgreSQL suite GREEN
**Owner:** backend test infrastructure
**Prerequisite:** None (can run independently)
**Depends on:** T-521-F (T-521 is PARTIAL — SQLite path still blocked)

## Slices

| Slice | Status | Description |
|---|---|---|
| T-524-A | DONE | PostgreSQL test DB provisioning, safety checks, env validation |
| T-524-B | DONE | Test-only domain config in phpunit.pgsql.xml |
| T-524-C | DONE | Fix audit log subject_id type mismatch |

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
