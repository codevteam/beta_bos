<?php

namespace App\Services;

use App\Contracts\PaymentInitiationResult;
use App\Contracts\PaymentServiceInterface;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\PaymentCallbackValidationException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use Illuminate\Support\Facades\DB;
use JsonException;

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
            callbackPayload: $payload,
            callbackSignature: $signature,
        );
    }

    public function verify(string $providerPaymentId): PaymentStatus
    {
        return PaymentStatus::Succeeded;
    }

    public function verifySignature(string $payload, string $signature): bool
    {
        $expected = hash_hmac('sha256', $payload, $this->hmacSecret);

        return hash_equals($expected, $signature);
    }

    public function handleCallback(string $payload, string $signature): void
    {
        if (! $this->verifySignature($payload, $signature)) {
            throw new \InvalidArgumentException('Invalid payment callback signature.');
        }

        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new PaymentCallbackValidationException('Malformed callback payload.');
        }

        $required = ['provider_payment_id', 'amount', 'currency'];
        foreach ($required as $field) {
            if (! is_array($data) || array_is_list($data) || ! array_key_exists($field, $data)) {
                throw new PaymentCallbackValidationException('Missing required callback field: '.$field);
            }
        }

        if (! is_string($data['provider_payment_id']) || $data['provider_payment_id'] === '') {
            throw new PaymentCallbackValidationException('Invalid provider_payment_id.');
        }

        // Deterministic fingerprint of the callback event: redelivering the
        // same signed payload produces the same key, so duplicate delivery can
        // never create a second attempt row (unique index on callback_key).
        $callbackKey = hash('sha256', $payload);

        $notification = null;

        DB::transaction(function () use ($data, $payload, $callbackKey, &$notification): void {
            // Read and lock the payment inside the transaction, then re-check
            // the status. Concurrent duplicate callbacks serialize on the row
            // lock and only the first one creates an attempt, a notification
            // and order state history.
            $payment = Payment::where('provider_payment_id', $data['provider_payment_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($payment->status->isFinal()) {
                return;
            }

            // The same callback event was already recorded (e.g. delivered
            // again while the payment was still pending). Nothing new is
            // created; the unique index below is the hard guarantee.
            if (PaymentAttempt::where('payment_id', $payment->id)
                ->where('callback_key', $callbackKey)
                ->exists()) {
                return;
            }

            if (! is_numeric($data['amount']) || (int) $data['amount'] !== (int) $payment->amount) {
                throw new \InvalidArgumentException('Payment amount mismatch.');
            }

            if (! is_string($data['currency']) || $data['currency'] !== $payment->currency) {
                throw new \InvalidArgumentException('Payment currency mismatch.');
            }

            $payment->update([
                'status' => PaymentStatus::Succeeded,
                'succeeded_at' => now(),
                'provider_callback' => $data,
            ]);

            PaymentAttempt::create([
                'payment_id' => $payment->id,
                'callback_key' => $callbackKey,
                'status' => PaymentStatus::Succeeded->value,
                'provider_ref' => $data['provider_payment_id'] ?? null,
                'provider_status' => $data['status'] ?? 'succeeded',
                'request_payload' => json_decode($payload, true, 512, JSON_THROW_ON_ERROR),
                'response_payload' => $data,
            ]);

            $order = $payment->order;
            $order->update(['status' => OrderStatus::Paid, 'paid_at' => now()]);
            $order->recordStateHistory('order.paid', OrderStatus::PendingPayment, [
                'payment_id' => $payment->id,
            ]);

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

        if ($notification !== null) {
            $this->notifier->dispatch($notification);
        }
    }
}
