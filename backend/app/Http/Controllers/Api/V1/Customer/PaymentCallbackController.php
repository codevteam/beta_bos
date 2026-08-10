<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Contracts\PaymentServiceInterface;
use App\Http\Controllers\Controller;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        try {
            $this->paymentService->handleCallback($payload, $signature);
        } catch (\InvalidArgumentException $e) {
            abort(403, $e->getMessage());
        }

        return response()->json(['status' => 'processed']);
    }
}
