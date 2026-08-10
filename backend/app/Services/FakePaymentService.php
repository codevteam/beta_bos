<?php

namespace App\Services;

use App\Contracts\PaymentInitiationResult;
use App\Contracts\PaymentServiceInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class FakePaymentService implements PaymentServiceInterface
{
    private string $hmacSecret;

    public function __construct(private readonly TransactionalNotifier $notifier)
    {
        $this->hmacSecret = config('app.key');
    }

    public function initiate(Order $order, string $idempotencyKey): PaymentInitiationResult
    {
        $payment = Payment::create([
            'tenant_id' => $order->tenant_id,
            'order_id' => $order->id,
            'status' => PaymentStatus::Pending,
            'amount' => $order->total_amount,
            'currency' => $order->currency,
            'provider_payment_id' => 'fake_'.$order->id.'_'.str()->random(8),
            'idempotency_key' => $idempotencyKey,
        ]);

        $payload = json_encode([
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'provider_payment_id' => $payment->provider_payment_id,
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => 'succeeded',
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac('sha256', $payload, $this->hmacSecret);

        return new PaymentInitiationResult(
            providerPaymentId: $payment->provider_payment_id,
            callbackUrl: URL::temporarySignedRoute(
                'api.v1.payments.callback',
                now()->addMinutes(30),
                []
            ),
            callbackPayload: $payload,
            callbackSignature: $signature,
        );
    }

    public function verify(string $providerPaymentId): PaymentStatus
    {
        return PaymentStatus::Succeeded;
    }

    public function handleCallback(string $payload, string $signature): void
    {
        $expected = hash_hmac('sha256', $payload, $this->hmacSecret);

        if (! hash_equals($expected, $signature)) {
            throw new \InvalidArgumentException('Invalid payment callback signature.');
        }

        $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);

        $payment = Payment::where('provider_payment_id', $data['provider_payment_id'])->firstOrFail();

        if ($payment->status->isFinal()) {
            return;
        }

        if ((int) $data['amount'] !== (int) $payment->amount) {
            throw new \InvalidArgumentException('Payment amount mismatch.');
        }

        if ($data['currency'] !== $payment->currency) {
            throw new \InvalidArgumentException('Payment currency mismatch.');
        }

        $notification = null;

        DB::transaction(function () use ($payment, $data, &$notification): void {
            $payment->update([
                'status' => PaymentStatus::Succeeded,
                'succeeded_at' => now(),
                'provider_callback' => $data,
            ]);

            $order = $payment->order;
            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);

            $notification = $this->notifier->record(
                type: 'payment.succeeded',
                tenantId: $payment->tenant_id,
                orderId: $order->id,
                payload: [
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                ],
            );
        });

        $this->notifier->dispatch($notification);
    }
}
