<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_home_page_shows_active_products_and_categories(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create(['name' => 'کفش', 'slug' => 'shoes']);
        $activeProduct = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'کفش ورزشی',
            'status' => ProductStatus::Active,
            'slug' => 'running-shoe',
        ]);
        ProductVariant::factory()->for($activeProduct)->create([
            'name' => 'سایز 40',
            'price' => 1_250_000,
            'status' => 'active',
        ]);

        $response = $this->tenantRequest('get', '/', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertSee('کفش ورزشی')
            ->assertSee('1,250,000')
            ->assertSee('کفش');
    }

    public function test_product_detail_page_shows_active_product(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'کفش رسمی',
            'status' => ProductStatus::Active,
            'slug' => 'formal-shoe',
            'description' => 'توصیف محصول',
        ]);
        ProductVariant::factory()->for($product)->create([
            'name' => 'سایز 41',
            'price' => 2_000_000,
            'stock_quantity' => 5,
            'status' => 'active',
        ]);

        $response = $this->tenantRequest('get', '/products/formal-shoe', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertSee('کفش رسمی')
            ->assertSee('توصیف محصول')
            ->assertSee('2,000,000')
            ->assertSee('موجودی: 5 عدد');
    }

    public function test_product_detail_returns_404_for_draft_product(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'پیش‌نویس',
            'status' => ProductStatus::Draft,
            'slug' => 'draft-product',
        ]);

        $this->tenantRequest('get', '/products/draft-product', host: $this->tenantHosts[$tenant->id])
            ->assertNotFound();
    }

    public function test_product_detail_returns_404_for_archived_product(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'آرشیو',
            'status' => ProductStatus::Archived,
            'slug' => 'archived-product',
        ]);

        $this->tenantRequest('get', '/products/archived-product', host: $this->tenantHosts[$tenant->id])
            ->assertNotFound();
    }

    public function test_storefront_respects_tenant_isolation(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();

        $categoryA = Category::factory()->for($tenantA)->create(['name' => 'دسته A']);
        $productA = Product::factory()->for($tenantA)->for($categoryA)->create([
            'name' => 'محصول A',
            'status' => ProductStatus::Active,
            'slug' => 'product-a',
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $categoryB = Category::factory()->for($tenantB)->create(['name' => 'دسته B']);
        $productB = Product::factory()->for($tenantB)->for($categoryB)->create([
            'name' => 'محصول B',
            'status' => ProductStatus::Active,
            'slug' => 'product-b',
        ]);
        ProductVariant::factory()->for($productB)->create(['price' => 2000, 'status' => 'active']);

        $responseA = $this->tenantRequest('get', '/', host: $this->tenantHosts[$tenantA->id]);
        $responseA->assertOk()
            ->assertSee('محصول A')
            ->assertDontSee('محصول B');

        $responseB = $this->tenantRequest('get', '/', host: $this->tenantHosts[$tenantB->id]);
        $responseB->assertOk()
            ->assertSee('محصول B')
            ->assertDontSee('محصول A');

        $this->tenantRequest('get', '/products/product-b', host: $this->tenantHosts[$tenantA->id])
            ->assertNotFound();
    }

    public function test_categories_page_lists_active_categories(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create(['name' => 'لباس', 'slug' => 'clothes']);
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'پیراهن',
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($product)->create(['price' => 500_000, 'status' => 'active']);

        $response = $this->tenantRequest('get', '/categories', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertSee('لباس')
            ->assertSee('پیراهن');
    }

    public function test_sitemap_xml_is_accessible(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create(['slug' => 'shoes']);
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
            'slug' => 'test-product',
        ]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $response = $this->tenantRequest('get', '/sitemap.xml', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertHeader('Content-Type', 'application/xml');

        $this->assertStringContainsString('<urlset', $response->content());
        $this->assertStringContainsString('/products/test-product', $response->content());
        $this->assertStringContainsString('/categories/shoes', $response->content());
    }

    public function test_robots_txt_is_accessible(): void
    {
        $response = $this->get('/robots.txt');

        $response->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8')
            ->assertSee('User-agent: *')
            ->assertSee('Sitemap:');
    }

    public function test_home_page_without_tenant_returns_404(): void
    {
        $this->get('/')->assertNotFound();
    }
}
