<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CartApiTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createVariant(int $stock = 10, int $price = 1_000_000): array
    {
        [$tenant] = $this->setUpTenantMember();

        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => 'active']);
        $variant = ProductVariant::factory()->for($product)->create([
            'price' => $price,
            'stock_quantity' => $stock,
            'status' => 'active',
        ]);

        return [$tenant, $variant];
    }

    #[Test]
    public function guest_can_add_item_to_cart_with_session_header(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $response = $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-001',
        ]);

        $response->assertCreated()
            ->assertJsonPath('item.variant_id', $variant->id)
            ->assertJsonPath('item.quantity', 2)
            ->assertJsonPath('item.price', $variant->price);
    }

    #[Test]
    public function cart_returns_items_and_total(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-002',
        ]);

        $response = $this->tenantRequest('get', '/api/v1/cart', [], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-002',
        ]);

        $response->assertOk()
            ->assertJsonPath('cart.items_count', 1)
            ->assertJsonPath('cart.total_amount', $variant->price * 2);
    }

    #[Test]
    public function cart_update_quantity(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $addResponse = $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-003',
        ]);

        $itemId = $addResponse->json('item.id');

        $this->tenantRequest('patch', "/api/v1/cart/items/{$itemId}", [
            'quantity' => 3,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-003',
        ])->assertOk()
            ->assertJsonPath('cart.items.0.quantity', 3)
            ->assertJsonPath('cart.total_amount', $variant->price * 3);
    }

    #[Test]
    public function cart_remove_item(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $addResponse = $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-004',
        ]);

        $itemId = $addResponse->json('item.id');

        $this->tenantRequest('delete', "/api/v1/cart/items/{$itemId}", [], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-004',
        ])->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);
    }

    #[Test]
    public function cart_clear(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-005',
        ]);

        $this->tenantRequest('delete', '/api/v1/cart', [], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'test-session-005',
        ])->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);
    }

    #[Test]
    public function authenticated_user_cart_is_scoped_to_user(): void
    {
        [$tenant, $variant] = $this->createVariant();
        [$tenantB] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id], [
            'X-Session-Id' => 'user-session-001',
        ]);

        $this->tenantRequest('get', '/api/v1/cart', [], null, $this->tenantHosts[$tenantB->id], [
            'X-Session-Id' => 'user-session-001',
        ])->assertOk()
            ->assertJsonPath('cart.items_count', 0);
    }
}
