# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**Status:** T-524-A DONE / T-524-B PROPOSED
**Owner:** backend test infrastructure
**Prerequisite:** None (can run independently)
**Depends on:** T-521-F (T-521 is BLOCKED until this is resolved)

## Slices

| Slice | Status | Description |
|---|---|---|
| T-524-A | DONE | PostgreSQL test DB provisioning, safety checks, env validation |
| T-524-B | PROPOSED | Migrate full suite from SQLite to PostgreSQL |

## T-524-A — PostgreSQL Test Environment Provisioning

### What was added

1. **PostgreSQL test-database provisioning:**
   - `docker/dev/init-test-db.sql` — idempotent, creates `beta_bos_test` on first container start
   - Volume mount in `docker-compose.core.yml` → `/docker-entrypoint-initdb.d/01-test-db.sql`
   - `backend/.env.testing.example` — documented credential placeholders (committed)
   - `backend/.env.testing` — real credentials, in `.gitignore` (never committed)
   - `backend/phpunit.pgsql.xml` — PHPUnit config (DB_CONNECTION and DB_DATABASE only; no credentials)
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

### Windows/Docker setup instructions

#### Prerequisites

- Docker Desktop running
- PHP 8.4.24 at `C:\php\php-8.4.24\php.exe`
- `.php/php.ini` (project PHP ini)
- pdo_pgsql extension enabled in `.php/php.ini`

#### Step 1: Start PostgreSQL

```powershell
# From project root
docker compose -p beta-bos-core -f docker-compose.core.yml up -d postgres
```

This starts PostgreSQL 16 with:
- Host: `127.0.0.1:5432`
- Databases: `beta_bos` (dev) + `beta_bos_test` (test, auto-created by init script)
- User: `beta_bos`
- Password: `change-me-local-only`

If the Docker volume already exists, the init script won't re-run. Create the
test database manually:

```bash
docker exec beta-bos-core-postgres-1 psql -U beta_bos -d postgres \
    -c "CREATE DATABASE beta_bos_test OWNER beta_bos"
```

Or use the setup script:

```bash
cd backend
DB_HOST=127.0.0.1 DB_PORT=5432 DB_USERNAME=beta_bos DB_PASSWORD=change-me-local-only \
  bash scripts/setup-test-db.sh
```

#### Step 2: Run migrations against test database

```powershell
# From backend/
set APP_ENV=testing
set DB_CONNECTION=pgsql
set DB_HOST=127.0.0.1
set DB_PORT=5432
set DB_DATABASE=beta_bos_test
set DB_USERNAME=beta_bos
set DB_PASSWORD=change-me-local-only
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan migrate --force
```

#### Step 3: Run tests with PostgreSQL

```powershell
# From backend/
set APP_ENV=testing
set DB_CONNECTION=pgsql
set DB_HOST=127.0.0.1
set DB_PORT=5432
set DB_DATABASE=beta_bos_test
set DB_USERNAME=beta_bos
set DB_PASSWORD=change-me-local-only
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --configuration phpunit.pgsql.xml
```

#### Step 4: Verify environment

```powershell
# From backend/
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --filter=EnvironmentValidationTest --configuration phpunit.pgsql.xml
```

Expected output: driver=pgsql, database=beta_bos_test, server version=16.x

### Safety checks

All checks run in `TestCase::setUp()` and block tests if unsafe:

| Check | Condition | Action |
|---|---|---|
| Production env | `APP_ENV = production` | Fail with clear message |
| Wrong driver | Driver is not `pgsql` | Fail with clear message |
| Wrong database | Database is not `beta_bos_test` | Fail with clear message |
| Credentials | From env only | Never hardcoded, never printed |

### setup-test-db.sh safety features

The script explicitly exports all database variables before running `artisan migrate`:

```bash
export APP_ENV=testing
export DB_CONNECTION=pgsql
export DB_HOST, DB_PORT, DB_DATABASE=beta_bos_test, DB_USERNAME, DB_PASSWORD
```

It also performs post-migration verification:
1. Confirms the active database is exactly `beta_bos_test`
2. Confirms the `migrations` table exists in `beta_bos_test`
3. Confirms `beta_bos` was NOT modified (table count check)

### File manifest

| File | Committed | Purpose |
|---|---|---|
| `docker/dev/init-test-db.sql` | Yes | Idempotent test DB creation |
| `docker-compose.core.yml` | Yes | Volume mount for init script |
| `backend/.env.testing.example` | Yes | Credential placeholders (documentation) |
| `backend/.env.testing` | No (`.gitignore`) | Real credentials |
| `backend/phpunit.pgsql.xml` | Yes | PHPUnit config (no credentials) |
| `backend/scripts/setup-test-db.sh` | Yes | Manual setup with safety checks |
| `backend/tests/TestCase.php` | Yes | Fail-closed safety checks |
| `backend/tests/Feature/EnvironmentValidationTest.php` | Yes | Asserts pgsql + beta_bos_test |

### Runtime proof (actual execution)

**Command:**
```
cd backend
APP_ENV=testing DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=beta_bos_test DB_USERNAME=beta_bos DB_PASSWORD=<redacted>
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --configuration phpunit.pgsql.xml
```

**Environment:**
- PHP: 8.4.24 (NTS Visual C++ 2022 x64)
- Laravel: v12.64.0
- PHPUnit: 11.5.56
- Database: PostgreSQL 16 (Alpine), driver pgsql
- Database name: beta_bos_test
- Migrations: 29 applied

**Full suite results:**
```
Tests: 544, Assertions: 1143, Errors: 14, Failures: 235, Risky: 1
Time: 00:31.718
```

**EnvironmentValidationTest results:**
```
OK (2 tests, 9 assertions)
```

**Safety checks verified (all before Docker):**
- Blocks SQLite driver: ✅
- Blocks `beta_bos` database: ✅
- Blocks production env: ✅
- Blocks non-beta_bos_test database: ✅

**Comparison with SQLite:**

| Metric | SQLite (pre-T-524) | PostgreSQL (T-524-A) | Delta |
|---|---|---|---|
| Total tests | 542 | 544 | +2 (new env tests) |
| Passed | 82 | 295 | **+213** |
| PDOException errors | 422 | **0** | **-422** |
| Assertion failures | 38 | 235 | +197 (revealed) |
| Total non-passing | 460 | 249 | **-211** |

The 235 assertion failures on PostgreSQL are pre-existing (not T-524 regressions):
- 92× 404→201: missing `PLATFORM_BASE_DOMAIN` env var in test config
- 49× 404→422: same root cause
- 38× 404→200: same root cause
- 21× 404→403: same root cause
- 10× 404→500: same root cause
- Remaining: various assertion mismatches

All 422 PDOException errors from SQLite transaction nesting are eliminated on
PostgreSQL (which supports native savepoints for nested transactions).

### Other verification

- Pint: 276 files, 0 violations ✅
- git diff --check: clean ✅
- `.env.testing` not committed: ✅ (in `.gitignore`)

---

## T-524-B — Migrate Full Suite to PostgreSQL (PROPOSED)

This slice would:
1. Add `PLATFORM_BASE_DOMAIN` and other missing env vars to `phpunit.pgsql.xml`
2. Change `phpunit.xml` to use PostgreSQL by default
3. Target: 544 passed, 0 errors, 0 failures

Not started yet.

## Root Cause (reference)

PHP 8.4 changed `SQLiteConnection::executeBeginTransactionStatement()` to use raw
`exec("BEGIN DEFERRED TRANSACTION")` instead of PDO's native `beginTransaction()`.
When `RefreshDatabase` wraps a test in a transaction, and a controller uses
`DB::transaction()`, SQLite in-memory cannot handle nested `BEGIN` statements.

PostgreSQL supports true nested transactions (savepoints) natively, eliminating
this class of issues entirely.
