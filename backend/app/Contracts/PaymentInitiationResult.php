<?php

namespace App\Contracts;

class PaymentInitiationResult
{
    public function __construct(
        public readonly string $providerPaymentId,
        public readonly string $callbackUrl,
        public readonly string $callbackPayload,
        public readonly string $callbackSignature,
    ) {}
}
