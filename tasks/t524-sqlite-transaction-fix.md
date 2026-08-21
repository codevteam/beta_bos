# T-524 — PHP 8.4 + SQLite Test Environment Stabilization

**وضعیت:** PROPOSED / PARKED (not ACTIVE, not NEXT)
**مالک:** backend test infrastructure
**پیش‌نیاز:** None (can run independently)
**وابسته به:** T-521-F (T-521 is BLOCKED until this is resolved)
**جایگزین:** T-523 (production restore drill) پس از رفع BLOCKED T-521

## هدف

Resolve the PHP 8.4 + SQLite in-memory transaction nesting issue that
causes 422 test errors across the full backend suite, allowing T-521-F
final verification to pass.

## Root Cause (confirmed with minimal proof)

PHP 8.4 changed `SQLiteConnection::executeBeginTransactionStatement()`
to use raw `exec("BEGIN DEFERRED TRANSACTION")` instead of PDO's native
`beginTransaction()`. When `RefreshDatabase` trait wraps a test in a
transaction, and a controller uses `DB::transaction()`, SQLite in-memory
cannot handle nested `BEGIN` statements.

**Minimal reproduction:**
```php
$db = new PDO('sqlite::memory:');
$db->exec('BEGIN DEFERRED TRANSACTION');   // OK (RefreshDatabase)
$db->exec('BEGIN DEFERRED TRANSACTION');   // FAILS (DB::transaction)
// → SQLSTATE[HY000]: General error: 1 cannot start a transaction within a transaction
```

**Stack trace:**
```
vendor/laravel/framework/src/Illuminate/Database/SQLiteConnection.php:33
vendor/laravel/framework/src/Illuminate/Database/Concerns/ManagesTransactions.php:154
```

**Environment:**
- PHP 8.4.24 (NTS Visual C++ 2022 x64)
- SQLite 3.53.2 (pdo_sqlite)
- Laravel v12.64.0
- PHPUnit 11.5.56
- Database: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` (phpunit.xml)

## Impact

- 422 of 542 tests fail with PDOException
- All affected tests use `RefreshDatabase` + HTTP requests that trigger
  controllers with `DB::transaction()`
- Unit tests, migration tests, and tests without DB::transaction() are
  unaffected
- Zero production impact (only test environment)

## Evidence

| Run | Total | Errors | Failures | Passed |
|---|---|---|---|---|
| Pre-T-521 (2f04646) | 411 | 300 | 38 | 73 |
| Post-T-521 (HEAD) | 542 | 422 | 38 | 82 |

The 38 assertion failures are identical at both commits (pre-existing
fixture issues, not related to this transaction problem).

## Candidate Fixes

### Option A: Configure SQLite EXCLUSIVE transaction mode

Add to `config/database.php` sqlite connection:
```php
'transaction_mode' => 'EXCLUSIVE',
```

SQLite EXCLUSIVE mode avoids the nested BEGIN issue by locking the
database exclusively. Simple one-line fix, but may change concurrency
behavior.

### Option B: Override TestCase to use SAVEPOINT-based nesting

Override the test base class to detect nested transactions and use
SAVEPOINT instead of BEGIN:
```php
protected function beginDatabaseTransaction($database)
{
    // Use SAVEPOINT for nested transaction support on SQLite
    if ($database->getConfig('driver') === 'sqlite') {
        $database->getPdo()->exec('SAVEPOINT test_transaction');
        return;
    }
    parent::beginDatabaseTransaction($database);
}
```

This preserves the current transaction isolation while avoiding the
nested BEGIN issue.

### Option C: Use PostgreSQL for test database

Change phpunit.xml to use PostgreSQL:
```xml
<env name="DB_CONNECTION" value="pgsql" force="true"/>
<env name="DB_DATABASE" value="testing" force="true"/>
```

PostgreSQL supports true nested transactions (savepoints) natively.
Requires PostgreSQL to be available in the dev environment.

### Option D: Downgrade PHP for test execution only

Use PHP 8.3 for `php artisan test` while keeping PHP 8.4 for
production. Requires nvm or multi-PHP setup.

## Acceptance Criteria

1. `artisan test` passes with 0 errors from PDOException
2. All existing tests maintain their current pass/fail behavior
   (38 assertion failures are pre-existing and out of scope)
3. Pint remains clean
4. Playwright suite remains unaffected
5. No production code changes (only test infrastructure)

## Recommendation

**Option A** (EXCLUSIVE transaction mode) is the smallest change and
most likely to work. If it introduces concurrency issues with parallel
test execution, fall back to **Option B** (SAVEPOINT override).
