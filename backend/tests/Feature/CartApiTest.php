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

        $response = $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id]);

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

        $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id]);

        $response = $this->actingAs($customer)->tenantRequest('get', '/api/v1/cart', [], null, $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertJsonPath('cart.items_count', 1)
            ->assertJsonPath('cart.total_amount', $variant->price * 2);
    }

    #[Test]
    public function cart_update_quantity(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);

        $addResponse = $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id]);

        $itemId = $addResponse->json('item.id');

        $this->actingAs($customer)->tenantRequest('patch', "/api/v1/cart/items/{$itemId}", [
            'quantity' => 3,
        ], null, $this->tenantHosts[$tenant->id])->assertOk()
            ->assertJsonPath('cart.items.0.quantity', 3)
            ->assertJsonPath('cart.total_amount', $variant->price * 3);
    }

    #[Test]
    public function cart_remove_item(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);

        $addResponse = $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id]);

        $itemId = $addResponse->json('item.id');

        $this->actingAs($customer)->tenantRequest('delete', "/api/v1/cart/items/{$itemId}", [], null, $this->tenantHosts[$tenant->id])
            ->assertOk()
            ->assertJsonPath('cart.items_count', 0)
            ->assertJsonPath('cart.total_amount', 0);
    }

    #[Test]
    public function cart_clear(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);

        $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 2,
        ], null, $this->tenantHosts[$tenant->id]);

        $this->actingAs($customer)->tenantRequest('delete', '/api/v1/cart', [], null, $this->tenantHosts[$tenant->id])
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

        // Same customer has an active membership in tenant B as well.
        TenantMembership::create([
            'tenant_id' => $tenantB->id,
            'user_id' => $customer->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variantA->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenantA->id]);

        // On tenant B's host, the same customer sees their (empty) tenant-B cart.
        $response = $this->actingAs($customer)->tenantRequest('get', '/api/v1/cart', [], null, $this->tenantHosts[$tenantB->id]);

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

        $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variantA->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenantB->id])
            ->assertNotFound();

        $this->assertDatabaseCount('cart_items', 0);
    }

    #[Test]
    public function cart_rejects_inactive_variant(): void
    {
        [$tenant, $variant] = $this->createVariant();
        $customer = $this->customerForTenant($tenant);
        $variant->update(['status' => 'draft']);

        $this->actingAs($customer)->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id])
            ->assertNotFound();

        $this->assertDatabaseCount('cart_items', 0);
    }
}
