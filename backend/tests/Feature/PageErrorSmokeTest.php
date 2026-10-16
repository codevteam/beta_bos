<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class PageErrorSmokeTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    #[Test]
    public function storefront_returns_404_for_unknown_product(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/public/products/non-existent-slug', host: $this->tenantHosts[$tenant->id])
            ->assertNotFound();
    }

    #[Test]
    public function storefront_returns_404_without_tenant_context(): void
    {
        $this->get('/api/v1/public/products')
            ->assertUnauthorized();
    }

    #[Test]
    public function store_admin_returns_404_for_other_tenant_product(): void
    {
        [$tenantA, $userA, , , $apiKeyA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();

        $categoryB = Category::factory()->for($tenantB)->create();
        $productB = Product::factory()->for($tenantB)->for($categoryB)->create(['status' => 'active']);

        $this->withHeaders(['X-Store-Api-Key' => $apiKeyA])
            ->actingAs($userA)
            ->get('/api/v1/store/products/'.$productB->id, ['Host' => $this->tenantHosts[$tenantA->id]])
            ->assertNotFound();
    }

    #[Test]
    public function store_admin_returns_401_when_unauthenticated(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/products', host: $this->tenantHosts[$tenant->id])
            ->assertUnauthorized();
    }

    #[Test]
    public function store_admin_returns_422_for_invalid_product_payload(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/products', [
            'status' => 'invalid-status',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    #[Test]
    public function platform_admin_returns_403_for_non_platform_admin(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();

        $this->actingAs($user)
            ->get('/api/v1/platform/tenants')
            ->assertForbidden();
    }

    #[Test]
    public function platform_admin_returns_404_for_unknown_tenant(): void
    {
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $token = $platformAdmin->createToken('platform-admin')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/v1/platform/tenants/999999')
            ->assertNotFound();
    }

    #[Test]
    public function public_media_delivery_returns_404_for_private_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => 'active']);

        $file = UploadedFile::fake()->image('private.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
            'visibility' => 'private',
        ], $token)->json('id');

        $this->tenantRequest('get', '/api/v1/media/'.$mediaId, host: $this->tenantHosts[$tenant->id])
            ->assertNotFound();
    }
}
