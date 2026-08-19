<?php

namespace App\Jobs;

use App\Contracts\PaymentServiceInterface;
use App\Models\Payment;
use App\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;
use Throwable;

class ProcessPaymentCallback implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 120, 300, 600, 900];

    public function __construct(
        public readonly string $payload,
        public readonly string $signature,
    ) {}

    public function handle(PaymentServiceInterface $paymentService): void
    {
        $context = app(TenantContext::class);
        $previous = $context->hasTenant() ? $context->tenant() : null;

        try {
            $this->resolveTenantContext($context);

            $paymentService->handleCallback($this->payload, $this->signature);
        } catch (InvalidArgumentException $e) {
            // Permanent validation failures (bad HMAC, amount/currency
            // mismatch, malformed payload) must fail fast and never consume
            // the transient retry budget.
            $this->fail($e);
        } finally {
            if ($previous !== null) {
                $context->set($previous);
            } else {
                $context->clear();
            }
        }
    }

    public function failed(Throwable $e): void
    {
        // Payment remains pending and order remains pending_payment.
        // No additional side effects.
        Log::channel('api')->critical('payment.callback_failed', [
            'callback_key' => hash('sha256', $this->payload),
            'exception' => $e::class,
        ]);
    }

    /**
     * A queue worker has no request context, so the payment's tenant is
     * resolved from the provider reference before the service runs. This keeps
     * the tenant-scoped global scope correct in real async processing.
     */
    private function resolveTenantContext(TenantContext $context): void
    {
        try {
            $data = json_decode($this->payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return;
        }

        $providerPaymentId = is_array($data) ? ($data['provider_payment_id'] ?? null) : null;

        if (! is_string($providerPaymentId) || $providerPaymentId === '') {
            return;
        }

        $payment = Payment::withoutGlobalScopes()
            ->where('provider_payment_id', $providerPaymentId)
            ->first();

        if ($payment?->tenant !== null) {
            $context->set($payment->tenant);
        }
    }
}
