<?php

namespace App\Jobs;

use App\Contracts\NotificationServiceInterface;
use App\Enums\NotificationStatus;
use App\Models\OutboundNotification;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendTransactionalNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [5, 15, 30];

    public function __construct(public readonly int $notificationId) {}

    public function handle(NotificationServiceInterface $service): void
    {
        $notification = OutboundNotification::withoutGlobalScopes()->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        $tenant = Tenant::find($notification->tenant_id);

        if ($tenant === null) {
            return;
        }

        $context = app(TenantContext::class);
        $context->set($tenant);

        try {
            $notification->increment('attempts');

            $service->send($notification->type, $notification->channel, $notification->payload ?? []);

            $notification->update([
                'status' => NotificationStatus::Sent,
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $notification->update([
                'status' => NotificationStatus::Failed,
                'last_error' => $e::class,
            ]);

            Log::channel('api')->warning('notification.delivery_failed', [
                'notification_id' => $notification->id,
                'exception' => $e::class,
            ]);

            // Let the queue retry the job up to $tries with $backoff.
            throw $e;
        } finally {
            $context->clear();
        }
    }
}
