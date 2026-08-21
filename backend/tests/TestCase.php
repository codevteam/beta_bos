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
     * - Must not target the development database (beta_bos).
     * - Must not run with production APP_ENV.
     * - DB credentials must come from environment configuration, not hardcoded.
     */
    private function assertTestEnvironmentSafe(): void
    {
        $dbDatabase = config('database.connections.'.config('database.default').'.database', '');
        $appEnv = config('app.env', '');

        // Block tests against the development database.
        if (strtolower($dbDatabase) === 'beta_bos') {
            $this->fail(
                'TEST SAFETY: Refusing to run against the development database (beta_bos). '
                .'Set DB_DATABASE to a test-specific database (e.g. beta_bos_test) in phpunit.xml '
                .'or .env.testing. Current value: '.$dbDatabase
            );
        }

        // Block tests in production environment.
        if (strtolower($appEnv) === 'production') {
            $this->fail(
                'TEST SAFETY: Refusing to run tests with APP_ENV=production. '
                .'Set APP_ENV=testing in phpunit.xml or .env.testing. '
                .'Current value: '.$appEnv
            );
        }
    }
}
