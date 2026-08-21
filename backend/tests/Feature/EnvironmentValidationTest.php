<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnvironmentValidationTest extends TestCase
{
    /**
     * Report the test environment database configuration.
     *
     * This test does NOT assert correctness of the database choice —
     * it only reports the current state so developers can verify setup.
     */
    public function test_report_test_environment(): void
    {
        $defaultConnection = config('database.default');
        $connectionConfig = config("database.connections.{$defaultConnection}");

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

        $report = sprintf(
            "Test Environment Report:\n"
            ."  Driver: %s\n"
            ."  Database: %s\n"
            ."  Host: %s\n"
            ."  Port: %s\n"
            ."  Server Version: %s\n"
            ."  APP_ENV: %s\n"
            ."  Migration Table: %s (%d migrations)\n",
            $driver,
            $database,
            $host,
            $port,
            $serverVersion,
            $appEnv,
            $hasMigrationTable ? 'exists' : 'missing',
            $migrationCount
        );

        // Assert basics — makes the test visible in results.
        $this->assertNotEmpty($driver, 'Database driver must be configured');
        $this->assertNotEmpty($database, 'Database name must be configured');
        $this->assertNotEquals('unknown', $driver, 'Database driver must be recognized');

        // Include report in assertion message for visibility.
        $this->assertTrue(true, $report);
    }
}
