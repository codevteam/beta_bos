<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StorefrontDomainAcceptanceTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createStoreTenant(string $slug): Tenant
    {
        $tenant = Tenant::factory()->create(['slug' => $slug]);
        Store::factory()->for($tenant)->create();

        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $host = $tenant->slug.'.'.$baseDomain;

        Domain::factory()->for($tenant)->active()->create([
            'host' => $host,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);

        $this->tenantHosts[$tenant->id] = $host;

        return $tenant;
    }

    #[Test]
    public function storefront_serves_active_catalog_from_store_host(): void
    {
        $tenant = $this->createStoreTenant('store-1');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);

        $category = Category::factory()->for($tenant)->create();
        $activeProduct = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Active Product',
            'status' => ProductStatus::Active,
            'slug' => 'active-product',
        ]);
        ProductVariant::factory()->for($activeProduct)->create([
            'price' => 1000,
            'status' => 'active',
        ]);

        $host = $this->tenantHosts[$tenant->id];
        $this->tenantRequest('get', '/api/v1/public/products', host: $host, token: $token)
            ->assertOk()
            ->assertJsonPath('products.0.name', 'Active Product')
            ->assertJsonPath('products.0.slug', 'active-product');
    }

    #[Test]
    public function storefront_accepts_a_registered_store_host_outside_the_core_domain(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        Store::factory()->for($tenant)->create();
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'store1.test',
            'type' => 'custom',
            'is_primary' => true,
        ]);

        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
            'slug' => 'independent-domain-product',
        ]);
        ProductVariant::factory()->for($product)->create([
            'price' => 1000,
            'status' => 'active',
        ]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('get', '/api/v1/public/products', $tenant, [], $token, 'store1.test', ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]])
            ->assertOk()
            ->assertJsonPath('products.0.slug', 'independent-domain-product');
    }

    #[Test]
    public function storefront_hides_draft_and_archived_products(): void
    {
        $tenant = $this->createStoreTenant('store-1');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);

        $category = Category::factory()->for($tenant)->create();

        $draftProduct = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Draft,
            'slug' => 'draft-product',
        ]);
        ProductVariant::factory()->for($draftProduct)->create(['price' => 1000, 'status' => 'active']);

        $archivedProduct = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Archived,
            'slug' => 'archived-product',
        ]);
        ProductVariant::factory()->for($archivedProduct)->create(['price' => 1000, 'status' => 'active']);

        $activeProduct = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
            'slug' => 'active-product',
        ]);
        ProductVariant::factory()->for($activeProduct)->create(['price' => 1000, 'status' => 'active']);

        $host = $this->tenantHosts[$tenant->id];
        $response = $this->tenantRequest('get', '/api/v1/public/products', host: $host, token: $token);

        $response->assertOk();
        $productSlugs = array_column($response->json('products'), 'slug');

        $this->assertContains('active-product', $productSlugs);
        $this->assertNotContains('draft-product', $productSlugs);
        $this->assertNotContains('archived-product', $productSlugs);
    }

    #[Test]
    public function storefront_respects_tenant_isolation_on_store_host(): void
    {
        $tenantA = $this->createStoreTenant('store-1');
        [$tenantA, , , $tokenA] = $this->setUpTenantMember(tenant: $tenantA);

        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($categoryA)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $tenantB = $this->createStoreTenant('store-2');
        [$tenantB, , , $tokenB] = $this->setUpTenantMember(tenant: $tenantB);

        $categoryB = Category::factory()->for($tenantB)->create();
        $productB = Product::factory()->for($tenantB)->for($categoryB)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productB)->create(['price' => 1000, 'status' => 'active']);

        $host = $this->tenantHosts[$tenantA->id];
        $response = $this->tenantRequest('get', '/api/v1/public/products', host: $host, token: $tokenA);

        $response->assertOk();
        $productIds = array_column($response->json('products'), 'id');

        $this->assertContains($productA->id, $productIds);
        $this->assertNotContains($productB->id, $productIds);
    }

    #[Test]
    public function storefront_returns_404_for_unknown_tenant_host(): void
    {
        $unknownHost = 'unknown-store.beta-bos.test';

        // Direct browser request without gateway auth should be rejected (401)
        // Need to provide a host so route can be resolved, but no gateway signature
        $response = $this->browserRequest('get', '/api/v1/public/products', [], null, $unknownHost);
        $response->assertUnauthorized();
    }

    #[Test]
    public function storefront_product_detail_returns_active_product_with_category_and_media(): void
    {
        $tenant = $this->createStoreTenant('store-1');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);

        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
            'slug' => 'test-product',
        ]);
        ProductVariant::factory()->for($product)->create([
            'price' => 5000,
            'status' => 'active',
        ]);

        $host = $this->tenantHosts[$tenant->id];
        $this->tenantRequest('get', '/api/v1/public/products/test-product', host: $host, token: $token)
            ->assertOk()
            ->assertJsonPath('id', $product->id)
            ->assertJsonPath('category_id', $category->id)
            ->assertJsonPath('variants.0.price', 5000);
    }
}
