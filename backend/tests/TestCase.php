<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertTestEnvironmentSafe();
    }

    /**
     * Fail-closed safety check: refuse to run tests in unsafe conditions.
     *
     * - Must not run with production APP_ENV.
     * - Database driver must be pgsql (PostgreSQL).
     * - Database name must be beta_bos_test.
     * - Must not target beta_bos, unknown databases, or arbitrary external databases.
     */
    private function assertTestEnvironmentSafe(): void
    {
        $default = config('database.default');
        $connectionConfig = config("database.connections.{$default}", []);
        $driver = $connectionConfig['driver'] ?? '';
        $database = $connectionConfig['database'] ?? '';
        $appEnv = config('app.env', '');

        // Block tests in production environment.
        if (strtolower($appEnv) === 'production') {
            $this->fail(
                'TEST SAFETY: Refusing to run tests with APP_ENV=production. '
                .'Set APP_ENV=testing in phpunit.xml or .env.testing. '
                .'Current value: '.$appEnv
            );
        }

        // Driver must be pgsql.
        if ($driver !== 'pgsql') {
            $this->fail(
                'TEST SAFETY: Database driver must be pgsql (PostgreSQL). '
                .'Set DB_CONNECTION=pgsql in phpunit.pgsql.xml or .env.testing. '
                .'Current driver: '.$driver
            );
        }

        // Database name must be exactly beta_bos_test.
        if ($database !== 'beta_bos_test') {
            $this->fail(
                'TEST SAFETY: Database must be beta_bos_test. '
                .'Set DB_DATABASE=beta_bos_test in phpunit.pgsql.xml or .env.testing. '
                .'Current value: '.$database
            );
        }
    }
}
