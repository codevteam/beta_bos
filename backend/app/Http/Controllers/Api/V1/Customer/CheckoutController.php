<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Contracts\PaymentServiceInterface;
use App\Enums\OrderStatus;
use App\Http\Controllers\Api\V1\Concerns\SerializesOrders;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Services\ShippingService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class CheckoutController extends Controller
{
    use SerializesOrders;

    public function __construct(
        private readonly PaymentServiceInterface $paymentService,
        private readonly ShippingService $shipping,
        private readonly CartService $cartService,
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
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.variant_id' => ['required_with:items', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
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

        if (empty($data['items'])) {
            $cart = $this->resolveCart($request);
            $cartItems = $this->cartService->getCartItems($cart);

            if (empty($cartItems)) {
                throw ValidationException::withMessages([
                    'items' => ['Cart is empty.'],
                ]);
            }

            $data['items'] = $cartItems;
        }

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
                'shipping_method' => $this->shipping->getMethod(),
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

        if (! empty($data['items']) && isset($cart)) {
            $this->cartService->clearCart($cart);
        }

        $host = $request->getHost();
        $originalAppUrl = config('app.url');
        if ($host !== '' && parse_url($originalAppUrl, PHP_URL_HOST) !== $host) {
            config(['app.url' => 'http://'.$host]);
        }

        try {
            $callbackUrl = URL::temporarySignedRoute(
                'api.v1.payments.callback',
                now()->addMinutes(30),
                [],
            );
        } finally {
            config(['app.url' => $originalAppUrl]);
        }

        return response()->json([
            'order' => $this->serializeOrder($order),
            'payment' => [
                'provider_payment_id' => $initiation->providerPaymentId,
                'callback_url' => $callbackUrl,
                'callback_payload' => $initiation->callbackPayload,
                'callback_signature' => $initiation->callbackSignature,
            ],
        ], Response::HTTP_CREATED);
    }

    private function resolveCart(Request $request): Cart
    {
        $user = $request->user();
        $sessionId = $request->header('X-Session-Id');

        if ($user !== null) {
            return $this->cartService->resolveCart($user->id, null);
        }

        if ($sessionId !== null) {
            return $this->cartService->resolveCart(null, $sessionId);
        }

        return $this->cartService->resolveCart(null, 'guest-'.uniqid());
    }
}
