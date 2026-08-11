<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CatalogAcceptanceTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_complete_the_catalog_and_media_acceptance_flow(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $category = $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Shoes',
            'slug' => 'shoes',
        ], $token)->assertCreated();

        $product = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Running Shoe',
            'category_id' => $category->json('id'),
            'status' => ProductStatus::Draft->value,
        ], $token)->assertCreated();

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->json('id').'/variants', [
            'sku' => 'SHOE-001',
            'price' => 1_250_000,
            'stock_quantity' => 4,
            'status' => ProductStatus::Active->value,
        ], $token)->assertCreated();

        $variant = $this->tenantRequest('post', '/api/v1/store/products/'.$product->json('id').'/variants', [
            'sku' => 'SHOE-002',
            'price' => 1_100_000,
            'stock_quantity' => 2,
            'status' => ProductStatus::Draft->value,
        ], $token)->assertCreated();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->json('id').'/variants/'.$variant->json('id'), [
            'name' => 'Running Shoe Updated',
        ], $token)->assertOk();

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->json('id').'/variants/'.$variant->json('id'), [], $token)
            ->assertOk()
            ->assertJsonPath('status', 'deleted');

        $firstMedia = $this->tenantRequest('post', '/api/v1/store/products/'.$product->json('id').'/media', [
            'file' => UploadedFile::fake()->image('first.jpg'),
        ], $token)->assertCreated();
        $secondMedia = $this->tenantRequest('post', '/api/v1/store/products/'.$product->json('id').'/media', [
            'file' => UploadedFile::fake()->image('second.png'),
        ], $token)->assertCreated();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->json('id').'/media/reorder', [
            'media_asset_ids' => [$secondMedia->json('id'), $firstMedia->json('id')],
        ], $token)->assertOk();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->json('id'), [
            'status' => ProductStatus::Active->value,
        ], $token)->assertOk();

        $response = $this->tenantRequest('get', '/api/v1/store/products/'.$product->json('id'), token: $token)
            ->assertOk()
            ->assertJsonPath('status', ProductStatus::Active->value)
            ->assertJsonPath('variants.0.sku', 'SHOE-001')
            ->assertJsonPath('media.0.id', $secondMedia->json('id'));

        $this->assertArrayNotHasKey('storage_key', $response->json('media.0'));
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'category.created']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product.created']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product_variant.created']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product_variant.updated']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product_variant.deleted']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product_media.attached']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product_media.reordered']);
        $this->assertDatabaseHas('audit_logs', ['tenant_id' => $tenant->id, 'event' => 'product.updated']);

        foreach (AuditLog::query()->where('tenant_id', $tenant->id)->get() as $audit) {
            $this->assertStringNotContainsString('storage_key', json_encode($audit->after_json));
        }
    }

    public function test_catalog_create_ignores_tenant_id_in_the_request_body(): void
    {
        [$tenantA, , , $tokenA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Tenant-bound',
            'slug' => 'tenant-bound',
            'tenant_id' => $tenantB->id,
        ], $tokenA, $this->tenantHosts[$tenantA->id])->assertCreated();

        $this->assertDatabaseHas('categories', [
            'tenant_id' => $tenantA->id,
            'slug' => 'tenant-bound',
        ]);
        $this->assertDatabaseMissing('categories', [
            'tenant_id' => $tenantB->id,
            'slug' => 'tenant-bound',
        ]);
    }

    public function test_tenant_b_gets_not_found_for_tenant_a_catalog_resource_ids(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->create(['category_id' => $categoryA->id]);

        [, , , $tokenB] = $this->setUpTenantMember(tenant: Tenant::factory()->create());

        $this->tenantRequest('get', '/api/v1/store/categories/'.$categoryA->id, token: $tokenB)
            ->assertNotFound();
        $this->tenantRequest('get', '/api/v1/store/products/'.$productA->id, token: $tokenB)
            ->assertNotFound();
        $this->tenantRequest('post', '/api/v1/store/products/'.$productA->id.'/variants', [
            'sku' => 'CROSS-TENANT',
            'price' => 1_000,
        ], $tokenB)->assertNotFound();
    }

    public function test_public_storefront_hides_draft_and_private_content(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $categoryA = Category::factory()->for($tenantA)->create();
        $draftProduct = Product::factory()->for($tenantA)->for($categoryA)->create(['status' => ProductStatus::Draft]);
        $activeProduct = Product::factory()->for($tenantA)->for($categoryA)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($activeProduct)->create(['status' => 'active', 'price' => 1_000]);

        $response = $this->tenantRequest('get', '/api/v1/public/products', host: $this->tenantHosts[$tenantA->id])
            ->assertOk();

        $productIds = array_column($response->json('products'), 'id');
        $this->assertNotContains($draftProduct->id, $productIds);
        $this->assertContains($activeProduct->id, $productIds);
    }

    public function test_public_storefront_respects_tenant_isolation(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($categoryA)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($productA)->create(['status' => 'active', 'price' => 1_000]);

        [$tenantB] = $this->setUpTenantMember();
        $categoryB = Category::factory()->for($tenantB)->create();
        $productB = Product::factory()->for($tenantB)->for($categoryB)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($productB)->create(['status' => 'active', 'price' => 1_000]);

        $response = $this->tenantRequest('get', '/api/v1/public/products', host: $this->tenantHosts[$tenantA->id])
            ->assertOk();

        $productIds = array_column($response->json('products'), 'id');
        $this->assertNotContains($productB->id, $productIds);
        $this->assertContains($productA->id, $productIds);
    }

    public function test_public_storefront_lists_categories_and_product_details_for_active_content(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $draftProduct = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Draft]);
        $activeProduct = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($activeProduct)->create(['status' => 'active', 'price' => 1_000]);

        $categoriesResponse = $this->tenantRequest('get', '/api/v1/public/categories', host: $this->tenantHosts[$tenant->id])
            ->assertOk();

        $categoryPayload = $categoriesResponse->json('categories.0');
        $this->assertSame($category->id, $categoryPayload['id']);
        $this->assertNotContains($draftProduct->id, array_column($categoryPayload['products'], 'id'));
        $this->assertContains($activeProduct->id, array_column($categoryPayload['products'], 'id'));

        $this->tenantRequest('get', '/api/v1/public/products/'.$activeProduct->slug, host: $this->tenantHosts[$tenant->id])
            ->assertOk()
            ->assertJsonPath('id', $activeProduct->id)
            ->assertJsonPath('variants.0.price', 1_000);
    }
}
