<?php

namespace App\Contracts;

interface NotificationServiceInterface
{
    /**
     * Deliver a transactional notification on the given channel.
     *
     * Implementations MUST throw on provider failure so the queued job can
     * retry the delivery. Payloads are internal and must never contain PII,
     * secrets or private storage keys.
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(string $type, string $channel, array $payload): void;
}
