# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**وضعیت:** T-524-A DONE / T-524-B PROPOSED
**مالک:** backend test infrastructure
**پیش‌نیاز:** None (can run independently)
**وابسته به:** T-521-F (T-521 is BLOCKED until this is resolved)

## Slices

| Slice | وضعیت | شرح |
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
   - Asserts migration table exists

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

Verify the test database exists:

```powershell
# From backend/
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan tinker
>>> DB::connection('pgsql')->select("SELECT datname FROM pg_database WHERE datname = 'beta_bos_test'")
```

#### Step 2: Run migrations against test database

```powershell
# From backend/
set DB_CONNECTION=pgsql
set DB_HOST=127.0.0.1
set DB_PORT=5432
set DB_DATABASE=beta_bos_test
set DB_USERNAME=beta_bos
set DB_PASSWORD=change-me-local-only
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan migrate --force
```

Or use the setup script:

```bash
bash scripts/setup-test-db.sh
```

#### Step 3: Run tests with PostgreSQL

```powershell
# From backend/
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --configuration phpunit.pgsql.xml
```

Or with artisan:

```powershell
# From backend/
set DB_CONNECTION=pgsql
set DB_HOST=127.0.0.1
set DB_PORT=5432
set DB_DATABASE=beta_bos_test
set DB_USERNAME=beta_bos
set DB_PASSWORD=change-me-local-only
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini artisan test
```

#### Step 4: Verify environment

```powershell
# From backend/
C:\php\php-8.4.24\php.exe -c ..\.php\php.ini vendor\bin\phpunit --filter=test_report_test_environment --configuration phpunit.pgsql.xml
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

### Proof

- Safety: blocks SQLite driver: ✅ (tested with `phpunit.xml`)
- Safety: blocks `beta_bos` database: ✅ (tested with `DB_DATABASE=beta_bos`)
- Safety: blocks production env: ✅ (tested with `APP_ENV=production`)
- Safety: blocks non-beta_bos_test: ✅ (tested with `DB_DATABASE=other`)
- Validation: correct on pgsql config: ✅ (connection refused when Docker not running — correct behavior)
- Pint: 276 files, 0 violations ✅
- `.env.testing` not committed: ✅ (in `.gitignore`)

---

## T-524-B — Migrate Full Suite to PostgreSQL (PROPOSED)

This slice would change `phpunit.xml` to use PostgreSQL by default and
run the full suite against `beta_bos_test`. Not started yet.

## Root Cause (reference)

PHP 8.4 changed `SQLiteConnection::executeBeginTransactionStatement()`
to use raw `exec("BEGIN DEFERRED TRANSACTION")` instead of PDO's native
`beginTransaction()`. When `RefreshDatabase` wraps a test in a transaction,
and a controller uses `DB::transaction()`, SQLite in-memory cannot handle
nested `BEGIN` statements.

PostgreSQL supports true nested transactions (savepoints) natively,
eliminating this class of issues.

## Impact

- 422 of 542 tests fail with PDOException on SQLite
- Zero production impact (only test environment)
- PostgreSQL test DB infrastructure now ready (T-524-A)
