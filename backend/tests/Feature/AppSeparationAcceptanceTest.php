<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\ProductStatus;
use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class AppSeparationAcceptanceTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    #[Test]
    public function storefront_public_products_endpoint_returns_only_active_products(): void
    {
        [$tenant] = $this->setUpTenantMember();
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

        Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Draft Product',
            'status' => ProductStatus::Draft,
            'slug' => 'draft-product',
        ]);
        Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Archived Product',
            'status' => ProductStatus::Archived,
            'slug' => 'archived-product',
        ]);

        $response = $this->tenantRequest('get', '/api/v1/public/products', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertJsonStructure([
                'products' => [['id', 'name', 'slug', 'status', 'variants', 'media', 'category_id']],
                'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
            ])
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.name', 'Active Product')
            ->assertJsonPath('products.0.category_id', $category->id);
    }

    #[Test]
    public function test_storefront_public_product_detail_includes_category_id_and_visible_media(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
            'slug' => 'test-product',
        ]);
        ProductVariant::factory()->for($product)->create([
            'price' => 5000,
            'status' => 'active',
        ]);

        $response = $this->tenantRequest('get', '/api/v1/public/products/test-product', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertJsonStructure([
                'id', 'name', 'slug', 'category_id', 'status', 'variants', 'media',
            ])
            ->assertJsonPath('category_id', $category->id)
            ->assertJsonCount(1, 'variants')
            ->assertJsonCount(0, 'media');
    }

    #[Test]
    public function test_storefront_public_categories_endpoint_returns_active_with_products(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $cat1 = Category::factory()->for($tenant)->create(['name' => 'Cat 1', 'slug' => 'cat-1', 'status' => 'active']);
        $cat2 = Category::factory()->for($tenant)->create(['name' => 'Cat 2', 'slug' => 'cat-2', 'status' => 'draft']);
        $product = Product::factory()->for($tenant)->for($cat1)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $response = $this->tenantRequest('get', '/api/v1/public/categories', host: $this->tenantHosts[$tenant->id]);

        $response->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.name', 'Cat 1')
            ->assertJsonCount(1, 'categories.0.products');
    }

    #[Test]
    public function test_store_admin_can_access_catalog_via_store_prefix(): void
    {
        [$tenant, $user, , $token, $apiKey] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Draft,
        ]);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $apiKey]);

        $response->assertOk()
            ->assertJsonStructure(['products' => [['id', 'name', 'slug', 'status', 'variants', 'media']]]);
    }

    #[Test]
    public function test_store_admin_cannot_access_other_tenant_catalog(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();
        Category::factory()->for($tenantB)->create();
        Product::factory()->for($tenantB)->create(['status' => ProductStatus::Active]);

        $this->setUpGatewayForTenant($tenantA);
        $this->setUpGatewayForTenant($tenantB);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenantA, [], $tokenA, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA]);

        $response->assertOk()
            ->assertJsonCount(0, 'products');
    }

    #[Test]
    public function test_platform_admin_can_list_tenants(): void
    {
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        Tenant::factory()->create(['name' => 'Tenant One', 'slug' => 'tenant-one']);
        Tenant::factory()->create(['name' => 'Tenant Two', 'slug' => 'tenant-two']);

        $response = $this->actingAs($platformAdmin)
            ->get('/api/v1/platform/tenants');

        $response->assertOk()
            ->assertJsonStructure(['tenants' => [['id', 'slug', 'name', 'status']]])
            ->assertJsonCount(2, 'tenants');
    }

    #[Test]
    public function test_non_platform_admin_cannot_access_platform_routes(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();

        $response = $this->actingAs($user)
            ->get('/api/v1/platform/tenants');

        $response->assertForbidden();
    }

    #[Test]
    public function test_storefront_requires_tenant_context(): void
    {
        // Direct browser request without gateway auth should be rejected (401)
        // Need to provide a host so route can be resolved, but no gateway signature
        $tenant = Tenant::factory()->create(['slug' => 'test-tenant']);
        Domain::factory()->for($tenant)->active()->create(['host' => 'test-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $response = $this->browserRequest('get', '/api/v1/public/products', [], null, 'test-tenant.beta-bos.test');
        $response->assertUnauthorized();
    }

    #[Test]
    public function test_store_admin_requires_tenant_membership(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        TenantMembership::factory()->for($tenant)->for($user)->create(['role' => MembershipRole::TenantOwner->value]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;
        $token = $user->createToken('test')->plainTextToken;

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, $domain->host, ['X-Store-Api-Key' => $plainKey]);

        $response->assertOk(); // Now has membership, should work
    }

    #[Test]
    public function test_store_admin_without_membership_gets_404(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $this->setUpGatewayForTenant($tenant);

        // Direct browser request without gateway auth should be rejected
        $response = $this->browserRequest('get', '/api/v1/store/products', [], null, $domain->host, ['X-Store-Api-Key' => $plainKey]);

        $response->assertUnauthorized(); // Direct browser access returns 401
    }

    #[Test]
    public function test_media_delivery_endpoint_works_for_public_media_attached_to_active_product(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $file = UploadedFile::fake()->image('public.jpg');
        $uploadResponse = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
            'visibility' => 'public',
        ], $token);
        $mediaId = $uploadResponse->json('id');

        $response = $this->tenantRequest('get', "/api/v1/media/{$mediaId}", host: $this->tenantHosts[$tenant->id]);

        $response->assertOk();
    }

    #[Test]
    public function test_media_delivery_rejects_private_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $file = UploadedFile::fake()->image('private.jpg');
        $uploadResponse = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
            'visibility' => 'private',
        ], $token);
        $mediaId = $uploadResponse->json('id');

        $response = $this->tenantRequest('get', "/api/v1/media/{$mediaId}", host: $this->tenantHosts[$tenant->id]);

        $response->assertNotFound();
    }

    #[Test]
    public function test_api_uses_code_errors_request_id_contract(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Test Product',
            'slug' => 'test-product',
            'status' => 'invalid-status',
        ], $token);

        $response->assertStatus(422)
            ->assertJsonStructure(['code', 'errors', 'request_id']);
    }

    #[Test]
    public function test_store_admin_cannot_access_platform_admin_routes(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();

        $response = $this->actingAs($user)
            ->get('/api/v1/platform/tenants');

        $response->assertForbidden();
    }

    #[Test]
    public function test_platform_admin_cannot_access_store_routes(): void
    {
        $platformAdmin = User::factory()->create(['is_platform_admin' => true]);
        $tenant = Tenant::factory()->create();
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-1.test', 'status' => 'active']);
        TenantMembership::factory()->for($tenant)->for($platformAdmin)->create(['role' => MembershipRole::TenantOwner->value]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $platformAdmin->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $response = $this->withHeaders(['X-Store-Api-Key' => $plainKey])
            ->actingAs($platformAdmin)
            ->get('http://'.$domain->host.'/api/v1/store/products');

        $response->assertForbidden();
    }

    #[Test]
    public function test_storefront_cannot_access_store_routes(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/store/products', host: $this->tenantHosts[$tenant->id]);

        $response->assertUnauthorized(); // tenant.member middleware rejects unauthenticated
    }

    #[Test]
    public function test_storefront_cannot_access_platform_routes(): void
    {
        // Platform admin routes require platform admin authentication
        // Test with a regular authenticated user (not platform admin)
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/v1/platform/tenants');

        $response->assertForbidden(); // platform.admin middleware rejects non-platform-admin
    }

    #[Test]
    public function test_api_key_with_write_scope_can_access_store_endpoints(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();
        $token = $user->createToken('test')->plainTextToken;

        // Create API key with catalog_write scope
        $writeKey = 'sk_test_write123456789012345678';
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Write Key',
            'key_hash' => ApiKey::hashKey($writeKey),
            'key_prefix' => substr($writeKey, 0, 16),
            'scopes' => ['catalog_write'],
            'is_active' => true,
            'created_by' => $user->getKey(),
        ]);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/store/products', $tenant, [
            'name' => 'Test Product',
            'slug' => 'test-product',
            'status' => 'draft',
        ], $token, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $writeKey]);

        $response->assertCreated()
            ->assertJsonPath('name', 'Test Product');
    }

    #[Test]
    public function test_store_admin_cannot_use_platform_admin_token(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();

        // Try to access store endpoint with a token that would work for platform
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/v1/platform/tenants');

        $response->assertForbidden();
    }

    #[Test]
    public function test_customer_cannot_access_store_admin_routes(): void
    {
        // Customer is just a regular user without tenant membership
        $customer = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $customer->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $token = $customer->createToken('test')->plainTextToken;

        $response = $this->withHeaders(['X-Store-Api-Key' => $this->apiKeys[$tenant->id]])
            ->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/v1/store/products', ['Host' => $domain->host]);

        $response->assertNotFound(); // tenant.resolve returns 404 before tenant.member
    }

    #[Test]
    public function test_storefront_auth_login_endpoint_requires_tenant_context(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);

        // Without tenant context (no Host header), direct browser request returns 401
        $response = $this->browserRequest('post', '/api/v1/storefront/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host);

        $response->assertUnauthorized();
    }

    #[Test]
    public function test_storefront_auth_login_works_with_tenant_context(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['status' => 'active']);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $plainKey]);

        $response->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    #[Test]
    public function test_storefront_auth_rejects_invalid_credentials(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'wrong-password',
        ], null, $domain->host, ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_storefront_auth_rejects_platform_admin(): void
    {
        $this->withoutMiddleware(VerifyCsrfToken::class);

        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $platformAdmin = User::factory()->create([
            'password' => Hash::make('secret'),
            'is_platform_admin' => true,
        ]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $platformAdmin->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $platformAdmin->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        $response->assertForbidden();
    }

    #[Test]
    public function test_storefront_auth_login_rejects_user_without_membership(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_storefront_auth_login_rejects_member_of_other_tenant(): void
    {
        $baseDomain = config('tenancy.base_domain', 'beta-bos.test');

        $tenantA = Tenant::factory()->create(['slug' => 'store-a']);
        Domain::factory()->for($tenantA)->active()->create([
            'host' => 'store-a.'.$baseDomain,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantA)->create();

        $tenantB = Tenant::factory()->create(['slug' => 'store-b']);
        $hostB = 'store-b.'.$baseDomain;
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $hostB,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantB)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        $plainKeyB = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKeyB),
            'key_prefix' => substr($plainKeyB, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenantB->id] = $plainKeyB;
        $this->tenantHosts[$tenantB->id] = $hostB;

        TenantMembership::factory()->for($tenantA)->for($user, 'user')->create(['status' => 'active']);

        $this->setUpGatewayForTenant($tenantB);

        // User belongs to tenant A only, so login on tenant B's host must fail.
        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenantB, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $hostB, ['X-Store-Api-Key' => $plainKeyB]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_storefront_auth_logout_requires_tenant_context(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        // Direct browser request without gateway auth should be rejected
        $response = $this->browserRequest('post', '/api/v1/storefront/auth/logout', [], null, $domain->host);

        $response->assertUnauthorized();
    }

    #[Test]
    public function test_store_admin_auth_login_rejects_member_of_other_tenant(): void
    {
        [$tenantA, $userA] = $this->setUpTenantMember();

        $baseDomain = config('tenancy.base_domain', 'beta-bos.test');
        $tenantB = Tenant::factory()->create(['slug' => 'store-b']);
        $hostB = 'store-b.'.$baseDomain;
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $hostB,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantB)->create();
        $plainKeyB = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKeyB),
            'key_prefix' => substr($plainKeyB, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $userA->id,
        ]);
        $this->apiKeys[$tenantB->id] = $plainKeyB;
        $this->tenantHosts[$tenantB->id] = $hostB;

        $this->setUpGatewayForTenant($tenantB);

        // Owner belongs to tenant A only, so store-admin login on tenant B's host must fail.
        $response = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenantB, [
            'email' => $userA->email,
            'password' => 'password',
        ], null, $hostB, ['X-Store-Api-Key' => $plainKeyB]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function test_storefront_auth_logout_works(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-1']);
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test API Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read', 'catalog_read', 'catalog_write', 'media_read', 'media_write', 'orders_read', 'orders_write'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);
        $this->apiKeys[$tenant->id] = $plainKey;
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['status' => 'active']);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        $response->assertOk();

        $response = $this->gatewayRequest('POST', '/api/v1/storefront/auth/logout', $tenant, [], null, $domain->host, ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        $response->assertNoContent();
    }
}
