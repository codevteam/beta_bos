<?php

namespace App\Console\Commands;

use App\Services\HealthCheckService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

class MonitoringCheckCommand extends Command
{
    protected $signature = 'monitoring:check';

    protected $description = 'Run safe readiness checks for dependencies and failure queues';

    public function handle(HealthCheckService $health): int
    {
        $checks = $health->check()['checks'];

        if ($checks['database'] === 'ok') {
            $this->addOperationalChecks($checks);
        } else {
            $checks['queue.failed_jobs'] = 'unavailable';
            $checks['queue.pending_jobs'] = 'unavailable';
            $checks['payment.stale_callbacks'] = 'unavailable';
            $checks['notifications.failed'] = 'unavailable';
            $checks['backup.postgres'] = 'unavailable';
            $checks['backup.redis'] = 'unavailable';
            $checks['backup.media'] = 'unavailable';
        }

        $failedChecks = array_keys(array_filter(
            $checks,
            static fn (string $status): bool => ! in_array($status, ['ok', 'skipped'], true),
        ));
        $status = $failedChecks === [] ? 'ok' : 'failed';

        $this->line(json_encode([
            'status' => $status,
            'checks' => $checks,
            'observed_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR));

        if ($failedChecks !== []) {
            Log::channel('api')->critical('monitoring.alert', [
                'failed_checks' => $failedChecks,
            ]);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Add counts and freshness states without returning job payloads or
     * backup paths. The external log/alert system can act on these statuses.
     *
     * @param  array<string, string>  $checks
     */
    private function addOperationalChecks(array &$checks): void
    {
        try {
            $failedJobs = DB::table('failed_jobs')->count();
            // Queue::size() reads the active backend. This is important in
            // production because the configured queue is Redis, not the
            // database jobs table used by the test environment.
            $pendingJobs = Queue::size();
            $stalePayments = DB::table('payments')
                ->where('status', 'pending')
                ->where('created_at', '<=', now()->subMinutes((int) config('monitoring.stale_payment_minutes')))
                ->count();
            $failedNotifications = DB::table('outbound_notifications')
                ->where('status', 'failed')
                ->count();

            $checks['queue.failed_jobs'] = $failedJobs === 0 ? 'ok' : 'failed';
            $checks['queue.pending_jobs'] = $pendingJobs <= (int) config('monitoring.queue_backlog_threshold') ? 'ok' : 'failed';
            $checks['payment.stale_callbacks'] = $stalePayments === 0 ? 'ok' : 'failed';
            $checks['notifications.failed'] = $failedNotifications === 0 ? 'ok' : 'failed';
        } catch (Throwable) {
            $checks['queue.failed_jobs'] = 'unavailable';
            $checks['queue.pending_jobs'] = 'unavailable';
            $checks['payment.stale_callbacks'] = 'unavailable';
            $checks['notifications.failed'] = 'unavailable';
        }

        foreach (['postgres', 'redis', 'media'] as $backup) {
            $checks['backup.'.$backup] = $this->backupStatus($backup);
        }
    }

    private function backupStatus(string $name): string
    {
        $directory = config('monitoring.backup_directories.'.$name);

        if (! is_string($directory) || $directory === '') {
            return app()->environment('production') ? 'not_configured' : 'skipped';
        }

        $files = glob($directory.'/*') ?: [];
        $files = array_filter($files, 'is_file');

        if ($files === []) {
            return 'failed';
        }

        $latest = max(array_map('filemtime', $files));
        $maxAge = (int) config('monitoring.backup_max_age_hours.'.$name);

        return $latest >= now()->subHours($maxAge)->timestamp ? 'ok' : 'stale';
    }
}
