<?php

namespace Tests\Feature;

use App\Jobs\ProcessPaymentCallback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class MonitoringReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_endpoint_reports_dependency_checks(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('checks.database', 'ok')
            ->assertJsonPath('checks.cache', 'ok');
    }

    public function test_monitoring_check_succeeds_when_operational_checks_are_healthy(): void
    {
        $this->artisan('monitoring:check')
            ->expectsOutputToContain('"status":"ok"')
            ->assertExitCode(0);
    }

    public function test_monitoring_check_fails_for_failed_jobs_without_printing_job_payload(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => 'credential=must-not-be-printed',
            'exception' => 'provider secret must-not-be-printed',
            'failed_at' => now(),
        ]);

        $this->artisan('monitoring:check')
            ->expectsOutputToContain('"status":"failed"')
            ->doesntExpectOutputToContain('must-not-be-printed')
            ->assertExitCode(1);
    }

    public function test_payment_callback_failure_log_contains_only_safe_identifiers(): void
    {
        $events = [];

        Log::listen(function (MessageLogged $event) use (&$events): void {
            $events[] = $event;
        });

        (new ProcessPaymentCallback('secret-payload', 'secret-signature'))
            ->failed(new RuntimeException('provider-secret-must-not-be-logged'));

        $event = collect($events)->first(
            static fn (MessageLogged $event): bool => $event->message === 'payment.callback_failed',
        );

        $this->assertNotNull($event);
        $this->assertArrayHasKey('callback_key', $event->context);
        $this->assertSame(RuntimeException::class, $event->context['exception']);
        $this->assertStringNotContainsString('secret', json_encode($event->context, JSON_THROW_ON_ERROR));
    }
}
