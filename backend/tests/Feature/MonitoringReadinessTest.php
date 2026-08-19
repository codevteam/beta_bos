<?php

namespace Tests\Feature;

use App\Jobs\ProcessPaymentCallback;
use App\Models\Tenant;
use App\Services\HealthCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Phar;
use PharData;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class MonitoringReadinessTest extends TestCase
{
    use RefreshDatabase;

    private string $backupRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupRoot = sys_get_temp_dir().DIRECTORY_SEPARATOR.'beta-bos-monitoring-'.Str::uuid();
        File::makeDirectory($this->backupRoot, 0750, true);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->backupRoot);

        parent::tearDown();
    }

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

    public function test_monitoring_uses_the_active_queue_connection_for_backlog(): void
    {
        Queue::shouldReceive('size')->once()->andReturn(101);

        $this->artisan('monitoring:check')
            ->expectsOutputToContain('"queue.pending_jobs":"failed"')
            ->assertExitCode(1);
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

    public function test_monitoring_check_fails_for_stale_payments_and_failed_notifications(): void
    {
        $tenant = Tenant::factory()->create();
        $now = now();
        $orderId = DB::table('orders')->insertGetId([
            'tenant_id' => $tenant->id,
            'status' => 'pending_payment',
            'total_amount' => 100,
            'currency' => 'IRR',
            'shipping_fee' => 0,
            'shipping_method' => 'standard',
            'customer_name' => 'Monitoring Test',
            'customer_email' => 'monitoring@example.test',
            'shipping_address' => json_encode(['country' => 'IR']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('payments')->insert([
            'tenant_id' => $tenant->id,
            'order_id' => $orderId,
            'status' => 'pending',
            'amount' => 100,
            'currency' => 'IRR',
            'created_at' => $now->copy()->subMinutes(30),
            'updated_at' => $now,
        ]);

        DB::table('outbound_notifications')->insert([
            'tenant_id' => $tenant->id,
            'order_id' => $orderId,
            'type' => 'monitoring.test',
            'channel' => 'fake',
            'payload' => json_encode(['safe' => true]),
            'status' => 'failed',
            'attempts' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $output = new BufferedOutput;
        $exitCode = $this->app['Illuminate\Contracts\Console\Kernel']->call('monitoring:check', [], $output);
        $actual = $output->fetch();

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('"payment.stale_callbacks":"failed"', $actual);
        $this->assertStringContainsString('"notifications.failed":"failed"', $actual);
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

    public function test_health_endpoint_returns_503_when_a_required_dependency_fails(): void
    {
        $this->app->instance(HealthCheckService::class, new class extends HealthCheckService
        {
            public function check(): array
            {
                return [
                    'status' => 'degraded',
                    'checks' => ['database' => 'failed', 'cache' => 'ok'],
                ];
            }
        });

        $this->getJson('/api/v1/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database', 'failed');
    }

    public function test_monitoring_alert_contains_only_check_names(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => 'private-payload',
            'exception' => 'private-exception',
            'failed_at' => now(),
        ]);

        $events = [];
        Log::listen(function (MessageLogged $event) use (&$events): void {
            $events[] = $event;
        });

        $this->artisan('monitoring:check')->assertExitCode(1);

        $event = collect($events)->first(
            static fn (MessageLogged $event): bool => $event->message === 'monitoring.alert',
        );

        $this->assertNotNull($event);
        $this->assertSame(['queue.failed_jobs'], $event->context['failed_checks']);
        $this->assertStringNotContainsString('private-', json_encode($event->context, JSON_THROW_ON_ERROR));
    }

    public function test_missing_backup_files_fail_monitoring(): void
    {
        $this->configureBackupDirectories();

        $output = $this->runMonitoringCheck();
        $this->assertStringContainsString('"backup.postgres":"failed"', $output);
        $this->assertStringContainsString('"backup.redis":"failed"', $output);
        $this->assertStringContainsString('"backup.media":"failed"', $output);
    }

    public function test_zero_byte_backup_files_fail_monitoring(): void
    {
        $this->configureBackupDirectories();

        foreach (['postgres', 'redis', 'media'] as $name) {
            touch($this->backupPath($name));
        }

        $output = $this->runMonitoringCheck();
        $this->assertStringContainsString('"status":"failed"', $output);
        $this->assertStringContainsString('"backup.postgres":"failed"', $output);
        $this->assertStringContainsString('"backup.redis":"failed"', $output);
        $this->assertStringContainsString('"backup.media":"failed"', $output);
    }

    public function test_corrupted_backup_files_fail_integrity_checks(): void
    {
        $this->configureBackupDirectories();

        File::put($this->backupPath('postgres'), 'not gzip');
        File::put($this->backupPath('redis'), 'not an rdb');
        File::put($this->backupPath('media'), 'not tar gzip');

        $output = $this->runMonitoringCheck();
        $this->assertStringContainsString('"status":"failed"', $output);
        $this->assertStringContainsString('"backup.postgres":"failed"', $output);
        $this->assertStringContainsString('"backup.redis":"failed"', $output);
        $this->assertStringContainsString('"backup.media":"failed"', $output);
    }

    public function test_stale_valid_backup_files_are_not_accepted(): void
    {
        $this->configureBackupDirectories();
        $this->createValidBackups();

        $stale = now()->subHours(2)->timestamp;
        foreach (['postgres', 'redis', 'media'] as $name) {
            touch($this->backupPath($name), $stale);
        }

        config([
            'monitoring.backup_max_age_hours.postgres' => 1,
            'monitoring.backup_max_age_hours.redis' => 1,
            'monitoring.backup_max_age_hours.media' => 1,
        ]);

        $output = $this->runMonitoringCheck();
        $this->assertStringContainsString('"backup.postgres":"stale"', $output);
        $this->assertStringContainsString('"backup.redis":"stale"', $output);
        $this->assertStringContainsString('"backup.media":"stale"', $output);
    }

    public function test_recent_valid_backups_pass_integrity_checks(): void
    {
        $this->configureBackupDirectories();
        $this->createValidBackups();

        $output = new BufferedOutput;
        $exitCode = $this->app['Illuminate\Contracts\Console\Kernel']->call('monitoring:check', [], $output);
        $actual = $output->fetch();

        $this->assertSame(0, $exitCode);
        $this->assertStringContainsString('"backup.postgres":"ok"', $actual);
        $this->assertStringContainsString('"backup.redis":"ok"', $actual);
        $this->assertStringContainsString('"backup.media":"ok"', $actual);
    }

    private function configureBackupDirectories(): void
    {
        foreach (['postgres', 'redis', 'media'] as $name) {
            File::makeDirectory($this->backupRoot.DIRECTORY_SEPARATOR.$name, 0750, true);
        }

        config([
            'monitoring.backup_directories.postgres' => $this->backupRoot.DIRECTORY_SEPARATOR.'postgres',
            'monitoring.backup_directories.redis' => $this->backupRoot.DIRECTORY_SEPARATOR.'redis',
            'monitoring.backup_directories.media' => $this->backupRoot.DIRECTORY_SEPARATOR.'media',
        ]);
    }

    private function backupPath(string $name): string
    {
        $extension = ['postgres' => 'sql.gz', 'redis' => 'rdb', 'media' => 'tar.gz'][$name];

        return $this->backupRoot.DIRECTORY_SEPARATOR.$name.DIRECTORY_SEPARATOR.'latest.'.$extension;
    }

    private function runMonitoringCheck(): string
    {
        $output = new BufferedOutput;
        $exitCode = $this->app['Illuminate\Contracts\Console\Kernel']->call('monitoring:check', [], $output);

        $this->assertSame(1, $exitCode);

        return $output->fetch();
    }

    private function createValidBackups(): void
    {
        $postgres = gzopen($this->backupPath('postgres'), 'wb');
        gzwrite($postgres, 'create table backup_marker (id integer);');
        gzclose($postgres);

        File::put($this->backupPath('redis'), 'REDIS0011'."\xFF".str_repeat("\x00", 8));

        $tarPath = $this->backupRoot.DIRECTORY_SEPARATOR.'media'.DIRECTORY_SEPARATOR.'latest.tar';
        File::put($this->backupRoot.DIRECTORY_SEPARATOR.'media-marker.txt', 'media');
        $archive = new PharData($tarPath);
        $archive->addFile($this->backupRoot.DIRECTORY_SEPARATOR.'media-marker.txt', 'media-marker.txt');
        $archive->compress(Phar::GZ);
        unset($archive);
        File::delete($tarPath);
    }
}
