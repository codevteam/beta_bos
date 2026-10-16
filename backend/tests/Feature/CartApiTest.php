<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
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

    private function customerForTenant(Tenant $tenant): User
    {
        $customer = User::factory()->create();

        TenantMembership::create([
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        return $customer;
    }

    #[Test]
    public function customer_can_add_item_to_cart(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $response = $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 2], $token);

        $response->assertCreated()
            ->assertJsonPath('item.variant_id', $variant->id)
            ->assertJsonPath('item.quantity', 2)
            ->assertJsonPath('item.price', $variant->price);

        $this->assertDatabaseHas('carts', [
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'session_id' => null,
        ]);
    }

    #[Test]
    public function cart_returns_items_and_total(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 2], $token);

        $response = $this->gatewayRequest('GET', '/api/v1/cart', $tenant, [], $token);

        $response->assertOk()
            ->assertJsonPath('cart.items_count', 1)
            ->assertJsonPath('cart.total_amount', $variant->price * 2);
    }

    #[Test]
    public function cart_update_quantity(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $addResponse = $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 1], $token);

        $itemId = $addResponse->json('item.id');

        $this->gatewayRequest('PATCH', "/api/v1/cart/items/{$itemId}", $tenant, ['quantity' => 3], $token)
            ->assertOk()
            ->assertJsonPath('cart.items.0.quantity', 3)
            ->assertJsonPath('cart.total_amount', $variant->price * 3);
    }

    #[Test]
    public function cart_remove_item(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $addResponse = $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 1], $token);

        $itemId = $addResponse->json('item.id');

        $this->gatewayRequest('DELETE', "/api/v1/cart/items/{$itemId}", $tenant, [], $token)
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);
    }

    #[Test]
    public function cart_clear(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;

        $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 2], $token);

        $this->gatewayRequest('DELETE', '/api/v1/cart', $tenant, [], $token)
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);
    }

    #[Test]
    public function customer_cart_does_not_leak_across_tenants(): void
    {
        [$tenantA, $variantA] = $this->createVariant();
        [$tenantB] = $this->setUpTenantMember();
        $customer = $this->customerForTenant($tenantA);
        $token = $customer->createToken('test')->plainTextToken;

        // Same customer has an active membership in tenant B as well.
        TenantMembership::create([
            'tenant_id' => $tenantB->id,
            'user_id' => $customer->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        $this->gatewayRequest('POST', '/api/v1/cart/items', $tenantA, ['variant_id' => $variantA->id, 'quantity' => 1], $token);

        // On tenant B's host, the same customer sees their (empty) tenant-B cart.
        $response = $this->gatewayRequest('GET', '/api/v1/cart', $tenantB, [], $token);

        $response->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);

        $this->assertDatabaseCount('carts', 2);
    }

    #[Test]
    public function cart_rejects_cross_tenant_variant(): void
    {
        [$tenantA, $variantA] = $this->createVariant();
        [$tenantB] = $this->setUpTenantMember();
        $customer = $this->customerForTenant($tenantB);
        $token = $customer->createToken('test')->plainTextToken;

        $this->gatewayRequest('POST', '/api/v1/cart/items', $tenantB, ['variant_id' => $variantA->id, 'quantity' => 1], $token)
            ->assertNotFound();

        $this->assertDatabaseCount('cart_items', 0);
    }

    #[Test]
    public function cart_rejects_inactive_variant(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $token = $customer->createToken('test')->plainTextToken;
        $variant->update(['status' => 'draft']);

        $this->gatewayRequest('POST', '/api/v1/cart/items', $tenant, ['variant_id' => $variant->id, 'quantity' => 1], $token)
            ->assertNotFound();

        $this->assertDatabaseCount('cart_items', 0);
    }
}
