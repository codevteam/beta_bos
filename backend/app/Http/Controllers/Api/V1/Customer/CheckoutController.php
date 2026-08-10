<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Contracts\PaymentServiceInterface;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Services\ShippingService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly PaymentServiceInterface $paymentService,
        private readonly ShippingService $shipping,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $idempotencyKey = $request->header('Idempotency-Key');

        if (! $idempotencyKey) {
            throw ValidationException::withMessages([
                'idempotency_key' => ['Idempotency-Key header is required.'],
            ]);
        }

        $existing = Order::where('tenant_id', $context->id())
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return response()->json([
                'order' => $this->serializeOrder($existing->load(['items', 'payment'])),
            ], 200);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'shipping_address' => ['required', 'array'],
            'shipping_address.line1' => ['required', 'string', 'max:255'],
            'shipping_address.line2' => ['nullable', 'string', 'max:255'],
            'shipping_address.city' => ['required', 'string', 'max:100'],
            'shipping_address.postal_code' => ['required', 'string', 'max:20'],
            'shipping_address.country' => ['required', 'string', 'size:2'],
            'notes' => ['nullable', 'string'],
        ]);

        [$order, $initiation] = DB::transaction(function () use ($data, $idempotencyKey, $request, $context) {
            $tenantId = $context->id();
            $items = [];
            $itemsTotal = 0;

            $variantIds = array_column($data['items'], 'variant_id');

            $variants = ProductVariant::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($variants->count() !== count(array_unique($variantIds))) {
                throw ValidationException::withMessages([
                    'items' => ['One or more variants do not belong to this store.'],
                ]);
            }

            foreach ($data['items'] as $item) {
                $variant = $variants->firstWhere('id', $item['variant_id']);

                if (! $variant) {
                    throw ValidationException::withMessages([
                        'items' => ['Invalid variant.'],
                    ]);
                }

                if ($variant->status !== 'active' || $variant->price <= 0) {
                    throw ValidationException::withMessages([
                        'items' => ['Variant '.$variant->sku.' is not available.'],
                    ]);
                }

                $quantity = $item['quantity'];

                if ($variant->stock_quantity < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => ['Insufficient stock for variant '.$variant->sku],
                    ]);
                }

                $variant->decrement('stock_quantity', $quantity);

                $lineTotal = $variant->price * $quantity;
                $itemsTotal += $lineTotal;

                $items[] = new OrderItem([
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'name' => $variant->name ?? $variant->product->name,
                    'price' => $variant->price,
                    'quantity' => $quantity,
                    'total_amount' => $lineTotal,
                ]);
            }

            $shippingFee = $this->shipping->calculate($itemsTotal);
            $totalAmount = $itemsTotal + $shippingFee;

            $order = Order::create([
                'tenant_id' => $tenantId,
                'user_id' => $request->user() ? $request->user()->id : null,
                'status' => OrderStatus::Draft,
                'total_amount' => $totalAmount,
                'currency' => config('app.currency', 'IRR'),
                'shipping_fee' => $shippingFee,
                'idempotency_key' => $idempotencyKey,
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'shipping_address' => $data['shipping_address'],
                'notes' => $data['notes'] ?? null,
            ]);

            $order->items()->saveMany($items);

            $initiation = $this->paymentService->initiate($order, $idempotencyKey);

            $order->update(['status' => OrderStatus::PendingPayment]);

            return [$order->load(['items', 'payment']), $initiation];
        });

        return response()->json([
            'order' => $this->serializeOrder($order),
            'payment' => [
                'provider_payment_id' => $initiation->providerPaymentId,
                'callback_url' => $initiation->callbackUrl,
                'callback_payload' => $initiation->callbackPayload,
                'callback_signature' => $initiation->callbackSignature,
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeOrder(Order $order): array
    {
        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'total_amount' => $order->total_amount,
            'shipping_fee' => $order->shipping_fee,
            'currency' => $order->currency,
            'customer_name' => $order->customer_name,
            'customer_email' => $order->customer_email,
            'shipping_address' => $order->shipping_address,
            'notes' => $order->notes,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'sku' => $item->sku,
                'name' => $item->name,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'total_amount' => $item->total_amount,
            ])->values(),
            'payment' => $order->payment ? [
                'id' => $order->payment->id,
                'status' => $order->payment->status->value,
                'amount' => $order->payment->amount,
                'provider_payment_id' => $order->payment->provider_payment_id,
            ] : null,
            'created_at' => $order->created_at?->toIso8601String(),
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }
}
