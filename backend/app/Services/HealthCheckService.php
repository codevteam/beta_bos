<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class HealthCheckService
{
    /**
     * Run only dependency checks that can return a safe status. The exception
     * details stay in server logs and never cross the health endpoint.
     *
     * @return array{status: string, checks: array<string, string>}
     */
    public function check(): array
    {
        $checks = [
            'database' => $this->databaseCheck(),
            'cache' => $this->cacheCheck(),
        ];

        return [
            'status' => in_array('failed', $checks, true) ? 'degraded' : 'ok',
            'checks' => $checks,
        ];
    }

    private function databaseCheck(): string
    {
        try {
            DB::select('select 1');

            return 'ok';
        } catch (Throwable) {
            return 'failed';
        }
    }

    private function cacheCheck(): string
    {
        $key = 'health-check-'.Str::uuid();

        try {
            Cache::put($key, true, 5);

            return Cache::get($key) === true ? 'ok' : 'failed';
        } catch (Throwable) {
            return 'failed';
        } finally {
            try {
                Cache::forget($key);
            } catch (Throwable) {
                // The check already reports a failed cache dependency. Cleanup
                // must not replace that safe status with a raw driver error.
            }
        }
    }
}
