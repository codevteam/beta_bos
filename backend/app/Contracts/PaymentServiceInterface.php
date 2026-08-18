<?php

namespace App\Contracts;

use App\Enums\PaymentStatus;
use App\Models\Order;

interface PaymentServiceInterface
{
    public function initiate(Order $order, string $idempotencyKey): PaymentInitiationResult;

    public function verify(string $providerPaymentId): PaymentStatus;

    public function verifySignature(string $payload, string $signature): bool;

    public function handleCallback(string $payload, string $signature): void;
}
