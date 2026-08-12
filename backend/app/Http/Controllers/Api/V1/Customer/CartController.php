<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\CartService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function index(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $cart = $this->resolveCart($request);
        $items = $this->cartService->getCartItems($cart);

        return response()->json([
            'cart' => [
                'id' => $cart->id,
                'items' => $items,
                'items_count' => count($items),
                'total_amount' => array_sum(array_column($items, 'total_amount')),
            ],
        ]);
    }

    public function addItem(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $cart = $this->resolveCart($request);
        $item = $this->cartService->addItem($cart, $data['variant_id'], $data['quantity']);

        return response()->json([
            'item' => [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'sku' => $item->variant->sku,
                'name' => $item->variant->name ?? $item->variant->product->name,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'total_amount' => $item->price * $item->quantity,
            ],
        ], 201);
    }

    public function updateItem(Request $request, int $itemId): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $cart = $this->resolveCart($request);
        $item = $cart->items()->where('id', $itemId)->firstOrFail();

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0'],
        ]);

        $this->cartService->updateItemQuantity($item, $data['quantity']);

        $items = $this->cartService->getCartItems($cart);

        return response()->json([
            'cart' => [
                'id' => $cart->id,
                'items' => $items,
                'items_count' => count($items),
                'total_amount' => array_sum(array_column($items, 'total_amount')),
            ],
        ]);
    }

    public function removeItem(Request $request, int $itemId): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $cart = $this->resolveCart($request);
        $item = $cart->items()->where('id', $itemId)->firstOrFail();

        $this->cartService->removeItem($item);

        $items = $this->cartService->getCartItems($cart);

        return response()->json([
            'cart' => [
                'id' => $cart->id,
                'items' => $items,
                'items_count' => count($items),
                'total_amount' => array_sum(array_column($items, 'total_amount')),
            ],
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            abort(404);
        }

        $cart = $this->resolveCart($request);
        $this->cartService->clearCart($cart);

        return response()->json([
            'cart' => [
                'id' => $cart->id,
                'items' => [],
                'items_count' => 0,
                'total_amount' => 0,
            ],
        ]);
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
