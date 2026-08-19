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

        $files = array_values(array_filter(glob($directory.'/*') ?: [], 'is_file'));

        if ($files === []) {
            return 'failed';
        }

        usort($files, static function (string $left, string $right): int {
            return (filemtime($right) ?: 0) <=> (filemtime($left) ?: 0);
        });

        $latestFile = $files[0];
        $latest = filemtime($latestFile);

        if ($latest === false || filesize($latestFile) === false || filesize($latestFile) === 0) {
            return 'failed';
        }

        $maxAge = (int) config('monitoring.backup_max_age_hours.'.$name);

        if ($latest < now()->subHours($maxAge)->timestamp) {
            return 'stale';
        }

        return $this->backupIntegrity($name, $latestFile) ? 'ok' : 'failed';
    }

    private function backupIntegrity(string $name, string $file): bool
    {
        return match ($name) {
            'postgres' => $this->validGzip($file),
            'media' => $this->validTarGzip($file),
            // Redis RDB validation policy: require the documented REDIS
            // header/version and EOF marker plus the eight-byte checksum area.
            // This is bounded and does not load the backup into memory.
            'redis' => $this->validRedisRdb($file),
            default => false,
        };
    }

    private function validGzip(string $file): bool
    {
        $header = @file_get_contents($file, false, null, 0, 2);

        if ($header !== "\x1F\x8B") {
            return false;
        }

        $stream = @gzopen($file, 'rb');

        if ($stream === false) {
            return false;
        }

        $valid = true;

        while (! gzeof($stream)) {
            if (@gzread($stream, 8192) === false) {
                $valid = false;
                break;
            }
        }

        gzclose($stream);

        return $valid;
    }

    private function validTarGzip(string $file): bool
    {
        try {
            $archive = new \PharData($file);

            foreach ($archive as $_entry) {
                // Iteration forces Phar to read the complete archive index.
            }

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function validRedisRdb(string $file): bool
    {
        $size = filesize($file);

        if ($size === false || $size < 18) {
            return false;
        }

        $stream = @fopen($file, 'rb');

        if ($stream === false) {
            return false;
        }

        $header = fread($stream, 9);
        $footer = fseek($stream, -9, SEEK_END) === 0 ? fread($stream, 9) : false;
        fclose($stream);

        return is_string($header)
            && preg_match('/\AREDIS[0-9]{4}\z/', $header) === 1
            && is_string($footer)
            && strlen($footer) === 9
            && $footer[0] === "\xFF";
    }
}
