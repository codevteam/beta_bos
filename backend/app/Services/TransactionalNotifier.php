<?php

namespace App\Services;

use App\Enums\NotificationStatus;
use App\Jobs\SendTransactionalNotification;
use App\Models\OutboundNotification;
use Illuminate\Support\Facades\Log;
use Throwable;

class TransactionalNotifier
{
    /**
     * Record an outbound notification inside the caller's active DB
     * transaction, so the row commits atomically with the domain change.
     * Call ->dispatch() once the transaction has committed.
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(
        string $type,
        int $tenantId,
        ?int $orderId,
        array $payload,
        string $channel = 'fake',
    ): OutboundNotification {
        return OutboundNotification::create([
            'tenant_id' => $tenantId,
            'order_id' => $orderId,
            'type' => $type,
            'channel' => $channel,
            'payload' => $payload,
            'status' => NotificationStatus::Pending,
        ]);
    }

    /**
     * Dispatch the queued job for a recorded notification. Delivery failures
     * are logged, never propagated, so a notification can never fail the
     * caller (e.g. a payment callback or an order cancellation). The
     * notification stays pending and can be retried by a later sweep.
     */
    public function dispatch(OutboundNotification $notification): void
    {
        try {
            SendTransactionalNotification::dispatch($notification->id);
        } catch (Throwable $e) {
            Log::warning('notification.dispatch_failed', [
                'notification_id' => $notification->id,
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
