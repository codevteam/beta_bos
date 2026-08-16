<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class ValidationDualTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    // ── Happy paths ────────────────────────────────────────────────────────

    public function test_store_login_happy_path(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->post('http://'.$host.'/api/v1/store/auth/login', [
                'email' => $user->email,
                'password' => 'password',
            ])->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_store_register_happy_path(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-val-'.$tenant->id.'.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        $this->withHeaders(['Host' => $domain->host])
            ->post('/api/v1/store/register', [
                'slug' => 'validation-store',
                'store_name' => 'Validation Store',
                'manager_first_name' => 'Test',
                'manager_last_name' => 'User',
                'email' => 'validation-register@example.test',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ])->assertOk()
            ->assertJsonPath('user.email', 'validation-register@example.test');
    }

    public function test_product_create_happy_path(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Valid Product',
            'category_id' => $category->id,
            'status' => ProductStatus::Draft->value,
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'Valid Product');
    }

    public function test_variant_create_happy_path(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'VALID-SKU',
            'name' => 'Valid Variant',
            'price' => 1000,
            'status' => 'active',
        ], $token)->assertCreated()
            ->assertJsonPath('sku', 'VALID-SKU');
    }

    public function test_media_upload_happy_path(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => UploadedFile::fake()->image('valid.jpg', 800, 600),
            'visibility' => 'public',
        ], $token)->assertCreated()
            ->assertJsonPath('original_name', 'valid.jpg');
    }

    public function test_api_key_create_happy_path(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/api-keys', [
            'name' => 'Valid Key',
            'scopes' => ['catalog_read'],
        ], $token)->assertCreated()
            ->assertJsonPath('api_key.name', 'Valid Key');
    }

    public function test_tenant_create_happy_path(): void
    {
        $owner = User::factory()->create(['is_platform_admin' => true]);
        $token = $owner->createToken('platform-admin')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/platform/tenants', [
                'slug' => 'valid-tenant',
                'name' => 'Valid Tenant',
                'owner_email' => $owner->email,
                'store_name' => 'Valid Store',
                'timezone' => 'Asia/Tehran',
                'locale' => 'fa',
            ])->assertCreated()
            ->assertJsonPath('tenant.slug', 'valid-tenant');
    }

    // ── Backend validation failures ────────────────────────────────────────

    public function test_store_login_rejects_empty_payload(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $response = $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->postJson('http://'.$host.'/api/v1/store/auth/login', []);
        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_store_login_rejects_invalid_email(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->postJson('http://'.$host.'/api/v1/store/auth/login', [
                'email' => 'not-an-email',
                'password' => 'password',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_store_register_rejects_short_password(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-val2-'.$tenant->id.'.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        $response = $this->withHeaders(['Host' => $domain->host])
            ->postJson('/api/v1/store/register', [
                'slug' => 'test-store',
                'store_name' => 'Test Store',
                'manager_first_name' => 'Test',
                'manager_last_name' => 'User',
                'email' => 'shortpass@example.test',
                'password' => 'Short1!',
                'password_confirmation' => 'Short1!',
            ]);

        dump($response->status(), $response->getContent());
        $response->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_store_register_rejects_mismatched_password(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-val3-'.$tenant->id.'.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        $response = $this->withHeaders(['Host' => $domain->host])
            ->postJson('/api/v1/store/register', [
                'slug' => 'test-store-2',
                'store_name' => 'Test Store',
                'manager_first_name' => 'Test',
                'manager_last_name' => 'User',
                'email' => 'mismatch@example.test',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'DifferentPass1!',
            ]);

        dump($response->status(), $response->getContent());
        $response->assertUnprocessable()
            ->assertJsonValidationErrors('password');
    }

    public function test_product_create_rejects_missing_name(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/products', [
            'status' => ProductStatus::Draft->value,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_product_create_rejects_invalid_status(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Test',
            'status' => 'invalid_status',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_variant_create_rejects_missing_sku(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'price' => 1000,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('sku');
    }

    public function test_variant_create_rejects_negative_price(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'NEG-PRICE',
            'price' => -100,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('price');
    }

    public function test_media_upload_rejects_missing_file(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'visibility' => 'public',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_media_reorder_rejects_empty_ids(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/media/reorder', [
            'media_asset_ids' => [],
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('media_asset_ids');
    }

    public function test_api_key_create_rejects_missing_name(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/api-keys', [
            'scopes' => ['catalog_read'],
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_tenant_create_rejects_missing_fields(): void
    {
        $owner = User::factory()->create(['is_platform_admin' => true]);
        $token = $owner->createToken('platform-admin')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/platform/tenants', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug', 'name', 'owner_email', 'store_name']);
    }

    public function test_tenant_create_rejects_invalid_slug(): void
    {
        $owner = User::factory()->create(['is_platform_admin' => true]);
        $token = $owner->createToken('platform-admin')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/platform/tenants', [
                'slug' => 'INVALID SLUG!',
                'name' => 'Test',
                'owner_email' => $owner->email,
                'store_name' => 'Test Store',
            ])->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    // ── Field mismatch contract ────────────────────────────────────────────

    public function test_product_validation_uses_snake_case_matching_vue(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => '',
            'category_id' => 'not-a-number',
        ], $token);

        $response->assertUnprocessable();
        $this->assertArrayHasKey('name', $response->json('errors'));
        $this->assertArrayHasKey('category_id', $response->json('errors'));
    }

    public function test_variant_validation_uses_snake_case_matching_vue(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => '',
            'price' => 'not-a-number',
        ], $token);

        $response->assertUnprocessable();
        $this->assertArrayHasKey('sku', $response->json('errors'));
        $this->assertArrayHasKey('price', $response->json('errors'));
    }

    public function test_media_validation_uses_snake_case_matching_vue(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => 'not-a-file',
        ], $token);

        $response->assertUnprocessable();
        $this->assertArrayHasKey('file', $response->json('errors'));
    }

    public function test_auth_validation_field_names_match_vue_expectations(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $response = $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->postJson('http://'.$host.'/api/v1/store/auth/login', [
                'email' => 'invalid',
                'password' => '',
            ]);

        $response->assertUnprocessable();
        $errors = $response->json('errors');
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function test_register_validation_field_names_match_vue_expectations(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-val4-'.$tenant->id.'.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        $response = $this->withHeaders(['Host' => $domain->host])
            ->postJson('/api/v1/store/register', [
                'slug' => '',
                'store_name' => '',
                'manager_first_name' => '',
                'manager_last_name' => '',
                'email' => 'invalid',
                'password' => 'Short1!',
                'password_confirmation' => 'Mismatch1!',
            ]);

        $response->assertUnprocessable();
        $errors = $response->json('errors');
        $this->assertArrayHasKey('store_name', $errors);
        $this->assertArrayHasKey('slug', $errors);
        $this->assertArrayHasKey('manager_first_name', $errors);
        $this->assertArrayHasKey('manager_last_name', $errors);
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function test_api_key_validation_field_names_match_vue_expectations(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/api-keys', [
            'expires_at' => 'invalid-date',
        ], $token);

        $response->assertUnprocessable();
        $errors = $response->json('errors');
        $this->assertArrayHasKey('name', $errors);
        $this->assertArrayHasKey('expires_at', $errors);
    }
}
