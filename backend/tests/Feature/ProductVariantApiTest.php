<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class ProductVariantApiTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_create_and_update_variant(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'SKU-001',
            'name' => 'Red',
            'price' => 100000,
            'stock_quantity' => 10,
            'status' => ProductStatus::Active->value,
        ], $token)->assertCreated()
            ->assertJsonPath('sku', 'SKU-001')
            ->assertJsonPath('price', 100000);

        $this->assertDatabaseHas('product_variants', [
            'tenant_id' => $tenant->id,
            'product_id' => $product->id,
            'sku' => 'SKU-001',
            'price' => 100000,
            'stock_quantity' => 10,
        ]);

        $variantId = $response->json('id');
        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/variants/'.$variantId, [
            'price' => 90000,
        ], $token)->assertOk()
            ->assertJsonPath('price', 90000);

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/variants/'.$variantId, [], $token)
            ->assertOk()
            ->assertJsonPath('status', 'deleted');

        $this->assertDatabaseMissing('product_variants', [
            'id' => $variantId,
        ]);
    }

    public function test_active_variant_with_zero_price_is_rejected(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'SKU-ZERO',
            'price' => 0,
            'status' => ProductStatus::Active->value,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('price');
    }

    public function test_sku_must_be_unique_within_tenant(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        ProductVariant::factory()->for($product)->create(['sku' => 'UNIQUE-SKU']);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'UNIQUE-SKU',
            'price' => 1000,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('sku');
    }

    public function test_content_editor_cannot_change_stock_quantity(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::ContentEditor);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->for($product)->create(['price' => 1000]);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/variants/'.$variant->id, [
            'stock_quantity' => 5,
        ], $token)->assertForbidden();
    }

    public function test_owner_can_change_stock_quantity(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->for($product)->create(['price' => 1000]);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/variants/'.$variant->id, [
            'stock_quantity' => 5,
        ], $token)->assertOk()
            ->assertJsonPath('stock_quantity', 5);
    }

    public function test_sku_is_independent_across_tenants(): void
    {
        [$tenantA, $userA, , $tokenA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB] = $this->setUpTenantMember();

        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->create(['category_id' => $categoryA->id]);

        $categoryB = Category::factory()->for($tenantB)->create();
        $productB = Product::factory()->for($tenantB)->create(['category_id' => $categoryB->id]);

        $this->actingAs($userA, 'sanctum')
            ->tenantRequest('post', '/api/v1/store/products/'.$productA->id.'/variants', [
                'sku' => 'SHARED-SKU',
                'price' => 1000,
            ], host: $tenantA->slug.'.beta-bos.test')->assertCreated();

        $this->actingAs($userB, 'sanctum')
            ->tenantRequest('post', '/api/v1/store/products/'.$productB->id.'/variants', [
                'sku' => 'SHARED-SKU',
                'price' => 1000,
            ], host: $tenantB->slug.'.beta-bos.test')->assertCreated();
    }

    public function test_owner_can_update_variant_and_creates_audit(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->for($product)->create(['sku' => 'OLD']);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/variants/'.$variant->id, [
            'sku' => 'NEW',
        ], $token)->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'product_variant.updated',
            'subject_type' => ProductVariant::class,
            'subject_id' => $variant->id,
        ]);
    }

    public function test_owner_can_delete_variant_and_creates_audit(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->for($product)->create(['sku' => 'DEL']);

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/variants/'.$variant->id, [], $token)
            ->assertOk()
            ->assertJsonPath('status', 'deleted');

        $this->assertDatabaseMissing('product_variants', [
            'id' => $variant->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'product_variant.deleted',
            'subject_type' => ProductVariant::class,
            'subject_id' => $variant->id,
        ]);
    }

    public function test_cross_tenant_variant_access_is_denied(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        $categoryB = Category::factory()->create(['tenant_id' => $tenantA->id + 1]);
        $productB = Product::factory()->create(['tenant_id' => $tenantA->id + 1, 'category_id' => $categoryB->id]);
        $variantB = ProductVariant::factory()->for($productB)->create();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$productB->id.'/variants/'.$variantB->id, [
            'price' => 5000,
        ], $tokenB, $hostA)->assertForbidden();
    }
}
