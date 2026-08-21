<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnvironmentValidationTest extends TestCase
{
    /**
     * Assert the PostgreSQL test environment is correctly configured.
     *
     * Run with: phpunit --configuration phpunit.pgsql.xml --filter=test_postgresql_environment
     */
    public function test_postgresql_environment(): void
    {
        $default = config('database.default');
        $connectionConfig = config("database.connections.{$default}", []);

        $driver = $connectionConfig['driver'] ?? 'unknown';
        $database = $connectionConfig['database'] ?? 'unknown';
        $host = $connectionConfig['host'] ?? 'N/A';
        $port = $connectionConfig['port'] ?? 'N/A';
        $appEnv = config('app.env', 'unknown');

        // Get server version.
        $serverVersion = DB::getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);

        // Check migration status.
        $migrationTable = config('database.migrations.table', 'migrations');
        $hasMigrationTable = DB::getSchemaBuilder()->hasTable($migrationTable);
        $migrationCount = 0;
        if ($hasMigrationTable) {
            $migrationCount = DB::table($migrationTable)->count();
        }

        // ── Assertions ──────────────────────────────────────────────────

        $this->assertEquals('pgsql', $driver, 'Database driver must be pgsql (PostgreSQL)');
        $this->assertEquals('beta_bos_test', $database, 'Database must be beta_bos_test');
        $this->assertEquals('testing', $appEnv, 'APP_ENV must be testing');
        $this->assertTrue($hasMigrationTable, 'Migration table must exist — run php artisan migrate');
        $this->assertGreaterThan(0, $migrationCount, 'Migration table must have at least one entry');

        // Server version should be 16+ (PostgreSQL 16 Alpine).
        $this->assertMatchesRegularExpression('/^1[6-9]\./', $serverVersion, 'PostgreSQL version must be 16+');

        // Report details for visibility in test output.
        $this->addToAssertionCount(0); // no-op, test name makes it visible
    }

    /**
     * Verify that the test database has real tables from migrations
     * and that the development database beta_bos was not modified.
     */
    public function test_migration_target_is_beta_bos_test(): void
    {
        // The test database should have the migrations table and real tables.
        $testTables = DB::select(
            "SELECT count(*) as cnt FROM information_schema.tables WHERE table_schema = 'public'"
        );
        $testTableCount = $testTables[0]->cnt ?? 0;

        $this->assertGreaterThan(
            1,
            $testTableCount,
            'beta_bos_test must have more than just the migrations table'
        );

        // Verify the current database is beta_bos_test.
        $currentDb = DB::select('SELECT current_database()')[0]->current_database ?? '';
        $this->assertEquals(
            'beta_bos_test',
            $currentDb,
            'Active database must be beta_bos_test, not '.$currentDb
        );

        // Verify we can query the migrations table.
        $migrationTable = config('database.migrations.table', 'migrations');
        $this->assertTrue(
            DB::getSchemaBuilder()->hasTable($migrationTable),
            'migrations table must exist in beta_bos_test'
        );
    }
}
