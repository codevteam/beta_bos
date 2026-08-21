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

        // Server version should be 16+ (PostgreSQL 16 Alpine).
        $this->assertMatchesRegularExpression('/^1[6-9]\./', $serverVersion, 'PostgreSQL version must be 16+');

        // Report for visibility.
        $this->addToAssertionCount(0); // no-op, but the test name makes it visible
    }
}
