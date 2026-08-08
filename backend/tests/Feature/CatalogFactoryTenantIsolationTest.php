<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogFactoryTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_variant_factory_keeps_variant_tenant_aligned_with_product(): void
    {
        $tenant = Tenant::factory()->create();

        $product = Product::factory()->create(['tenant_id' => $tenant->id]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

        $this->assertSame($tenant->id, $variant->tenant_id);
        $this->assertSame($product->tenant_id, $variant->tenant_id);
    }
}
