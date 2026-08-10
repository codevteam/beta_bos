<?php

namespace App\Services;

use App\Contracts\NotificationServiceInterface;
use Illuminate\Support\Facades\Log;

class FakeNotificationService implements NotificationServiceInterface
{
    public function send(string $type, string $channel, array $payload): void
    {
        // No real provider is configured yet; record the delivery attempt.
        // Log only identifiers, never the payload values (no PII/secrets).
        Log::info('notification.delivered', [
            'type' => $type,
            'channel' => $channel,
        ]);
    }
}
