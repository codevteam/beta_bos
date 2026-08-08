<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_variant_factory_inherits_product_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $product = Product::factory()->for($tenant)->create();

        $variant = ProductVariant::factory()->for($product)->create();

        $this->assertSame($product->tenant_id, $variant->tenant_id);
        $this->assertSame($product->id, $variant->product_id);
    }

    public function test_category_factory_generates_slug(): void
    {
        $category = Category::factory()->create(['name' => 'Test Category']);

        $this->assertNotEmpty($category->slug);
    }

    public function test_media_asset_and_product_can_share_tenant_via_pivot(): void
    {
        $tenant = Tenant::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $product = Product::factory()->for($tenant)->create();
        $media = MediaAsset::factory()->for($tenant)->create();

        $product->mediaAssets()->attach($media->id, [
            'tenant_id' => $tenant->id,
            'sort_order' => 0,
        ]);

        $this->assertDatabaseHas('product_media', [
            'product_id' => $product->id,
            'media_asset_id' => $media->id,
            'tenant_id' => $tenant->id,
            'sort_order' => 0,
        ]);

        $loaded = $product->mediaAssets()->get();
        $this->assertCount(1, $loaded);
        $this->assertSame($tenant->id, $loaded->first()->tenant_id);
        $this->assertSame(0, $loaded->first()->pivot->sort_order);

        $context->clear();
    }
}
