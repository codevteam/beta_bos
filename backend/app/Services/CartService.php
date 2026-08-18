<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Tenancy\TenantContext;
use InvalidArgumentException;

class CartService
{
    public function __construct(private readonly TenantContext $context) {}

    public function resolveCart(?int $userId, ?string $sessionId): Cart
    {
        $tenantId = $this->context->id();

        $query = Cart::query()->where('tenant_id', $tenantId);

        if ($userId !== null) {
            $query->where('user_id', $userId)->whereNull('session_id');
        } elseif ($sessionId !== null) {
            $query->where('session_id', $sessionId)->whereNull('user_id');
        } else {
            throw new InvalidArgumentException('Unable to resolve cart.');
        }

        $cart = $query->first();

        if ($cart === null) {
            $cart = Cart::create([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'session_id' => $sessionId,
            ]);
        }

        return $cart;
    }

    public function addItem(Cart $cart, int $variantId, int $quantity): CartItem
    {
        $variant = ProductVariant::query()
            ->where('tenant_id', $cart->tenant_id)
            ->where('id', $variantId)
            ->where('status', 'active')
            ->firstOrFail();

        $item = $cart->items()->updateOrCreate(
            ['variant_id' => $variantId],
            [
                'quantity' => $quantity,
                'price' => $variant->price,
            ]
        );

        return $item;
    }

    public function updateItemQuantity(CartItem $item, int $quantity): CartItem
    {
        if ($quantity <= 0) {
            $item->delete();

            return $item;
        }

        $item->update(['quantity' => $quantity]);

        return $item;
    }

    public function removeItem(CartItem $item): void
    {
        $item->delete();
    }

    public function clearCart(Cart $cart): void
    {
        $cart->items()->delete();
    }

    public function getCartItems(Cart $cart): array
    {
        return $cart->items
            ->map(fn (CartItem $item) => [
                'id' => $item->id,
                'variant_id' => $item->variant_id,
                'sku' => $item->variant->sku,
                'name' => $item->variant->name ?? $item->variant->product->name,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'total_amount' => $item->price * $item->quantity,
            ])
            ->values()
            ->all();
    }
}
