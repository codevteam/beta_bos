<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Contracts\PaymentServiceInterface;
use App\Jobs\ProcessPaymentCallback;
use App\Models\Payment;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use JsonException;

class PaymentCallbackController extends Controller
{
    public function __construct(private readonly PaymentServiceInterface $paymentService) {}

    public function callback(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $payload = $request->getContent();
        $signature = $request->header('X-Signature', '');
        $requestId = $request->headers->get('X-Request-Id');

        if ($payload === '' || $signature === '') {
            return $this->error(
                'VALIDATION_ERROR',
                'Invalid callback payload or signature.',
                422,
                ['payload' => 'required', 'signature' => 'required'],
                $requestId,
            );
        }

        try {
            $data = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->error('VALIDATION_ERROR', 'Malformed callback payload.', 422, ['payload' => 'invalid_json'], $requestId);
        }

        if (! is_array($data) || array_is_list($data)) {
            return $this->error('VALIDATION_ERROR', 'Malformed callback payload.', 422, ['payload' => 'invalid_json'], $requestId);
        }

        // Only temporary signed callback URLs are allowed. The route's signed
        // middleware already rejects expired and modified signatures; a valid
        // permanent signature without expires is rejected here.
        if (! is_numeric($request->query('expires'))) {
            return $this->error('SIGNATURE_INVALID', 'Callback URL must be temporary and signed.', 403, ['expires' => 'required'], $requestId);
        }

        $required = ['provider_payment_id', 'amount', 'currency'];

        foreach ($required as $field) {
            if (! array_key_exists($field, $data)) {
                return $this->error('VALIDATION_ERROR', 'Missing required callback field: '.$field, 422, [$field => 'required'], $requestId);
            }
        }

        $invalidField = null;

        if (! is_string($data['provider_payment_id']) || $data['provider_payment_id'] === '') {
            $invalidField = 'provider_payment_id';
        } elseif (! is_numeric($data['amount'])) {
            $invalidField = 'amount';
        } elseif (! is_string($data['currency']) || $data['currency'] === '') {
            $invalidField = 'currency';
        }

        if ($invalidField !== null) {
            return $this->error('VALIDATION_ERROR', 'Invalid callback field: '.$invalidField, 422, [$invalidField => 'invalid'], $requestId);
        }

        if (! $this->paymentService->verifySignature($payload, $signature)) {
            return $this->error('PAYMENT_CALLBACK_ERROR', 'Invalid payment callback signature.', 403, ['signature' => 'invalid'], $requestId);
        }

        // The payment lookup is scoped by the resolved tenant context, so a
        // provider reference from another store is never accepted.
        $payment = Payment::where('provider_payment_id', $data['provider_payment_id'])->first();

        if ($payment === null) {
            return $this->error('VALIDATION_ERROR', 'Unknown provider payment.', 422, ['provider_payment_id' => 'not_found'], $requestId);
        }

        if ($payment->status->isFinal()) {
            return response()->json(['status' => 'processed']);
        }

        if ((int) $data['amount'] !== (int) $payment->amount) {
            return $this->error('PAYMENT_CALLBACK_ERROR', 'Payment amount mismatch.', 403, ['amount' => 'mismatch'], $requestId);
        }

        if ($data['currency'] !== $payment->currency) {
            return $this->error('PAYMENT_CALLBACK_ERROR', 'Payment currency mismatch.', 403, ['currency' => 'mismatch'], $requestId);
        }

        ProcessPaymentCallback::dispatch($payload, $signature);

        return response()->json(['status' => 'processed']);
    }

    private function error(string $code, string $message, int $status, array $params, ?string $requestId): JsonResponse
    {
        Log::channel('api')->warning('payment.callback_rejected', [
            'request_id' => $requestId,
            'reason_code' => $code,
            'status' => $status,
        ]);

        return response()->json([
            'code' => $code,
            'message' => $message,
            'request_id' => $requestId,
            'params' => $params,
        ], $status);
    }
}
