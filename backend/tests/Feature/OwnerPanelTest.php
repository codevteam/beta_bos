<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\OrderStatus;
use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_login_via_session(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $panelHost = 'panel.'.$tenant->slug.'.'.rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $apiKey]);

        if ($response->status() !== 200) {
            dump($response->getContent());
        }

        $response->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_owner_can_logout(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $panelHost = 'panel.'.$tenant->slug.'.'.rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $this->setUpGatewayForTenant($tenant);

        // Login first
        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $apiKey]);

        $loginResponse->assertOk();

        // Logout - use the same session (cookie jar maintains session)
        $logoutResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/logout', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $apiKey]);

        $logoutResponse->assertNoContent();
    }

    public function test_owner_can_create_product_via_api(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'کفش ورزشی',
            'description' => 'تست',
            'status' => 'draft',
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'کفش ورزشی');
    }

    public function test_owner_can_create_category_via_api(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'کفش',
            'slug' => 'shoes',
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'کفش');
    }

    public function test_owner_can_list_products_via_api(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        $category = Category::factory()->for($tenant)->create();
        Product::factory()->for($tenant)->for($category)->create(['name' => 'محصول تست']);

        $this->tenantRequest('get', '/api/v1/store/products', token: $token)
            ->assertOk()
            ->assertJsonPath('products.0.name', 'محصول تست');
    }

    public function test_owner_acceptance_flow_can_create_variant_media_and_publish_product(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $category = $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'کفش رسمی',
            'slug' => 'formal-shoes',
        ], $token)->assertCreated()->json();

        $product = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'کفش اداری',
            'description' => 'تست پذیرش پنل مالک',
            'status' => 'draft',
            'category_id' => $category['id'],
        ], $token)->assertCreated()->json();

        $variant = $this->tenantRequest('post', '/api/v1/store/products/'.$product['id'].'/variants', [
            'name' => 'سایز 40',
            'sku' => 'panel-acceptance-001',
            'price' => 1250000,
            'stock_quantity' => 8,
            'status' => 'active',
        ], $token)->assertCreated()->json();

        $media = $this->tenantRequest('post', '/api/v1/store/products/'.$product['id'].'/media', [
            'file' => UploadedFile::fake()->image('acceptance.jpg', 800, 600, 90),
            'visibility' => 'public',
        ], $token)->assertCreated()->json();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product['id'], [
            'status' => 'active',
        ], $token)->assertOk();

        $this->tenantRequest('get', '/api/v1/store/products/'.$product['id'], token: $token)
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('variants.0.sku', $variant['sku']);

        $this->assertDatabaseHas('product_media', [
            'product_id' => $product['id'],
            'media_asset_id' => $media['id'],
        ]);
    }

    public function test_owner_publish_requires_publishable_variant(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $category = $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'لباس',
            'slug' => 'clothes',
        ], $token)->assertCreated()->json();

        $product = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'پوشاک آزمایشی',
            'description' => 'بدون variant فعال',
            'status' => 'draft',
            'category_id' => $category['id'],
        ], $token)->assertCreated()->json();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product['id'], [
            'status' => 'active',
        ], $token)->assertUnprocessable();
    }

    public function test_unauthenticated_user_cannot_access_panel_api(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();

        $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->postJson('/api/v1/store/products', [
                'name' => 'ناشناخته',
                'status' => 'draft',
            ])->assertUnauthorized();

        $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->getJson('/api/v1/store/products')
            ->assertUnauthorized();
    }

    public function test_owner_acceptance_flow_can_list_view_and_cancel_order(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        $host = $this->tenantHosts[$tenant->id];

        $category = $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'کفش',
            'slug' => 'shoes',
        ], $token)->assertCreated()->json();

        $product = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'کفش پنل',
            'status' => 'draft',
            'category_id' => $category['id'],
        ], $token)->assertCreated()->json();

        $variant = $this->tenantRequest('post', '/api/v1/store/products/'.$product['id'].'/variants', [
            'name' => 'سایز 42',
            'sku' => 'panel-order-sku',
            'price' => 1500000,
            'stock_quantity' => 5,
            'status' => 'active',
        ], $token)->assertCreated()->json();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product['id'], [
            'status' => 'active',
        ], $token)->assertOk();

        // Create a customer for checkout authentication
        $customer = User::factory()->create();
        TenantMembership::create([
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        $checkout = $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', [
            'items' => [['variant_id' => $variant['id'], 'quantity' => 2]],
            'customer_name' => 'مشتری آزمون',
            'customer_email' => 'customer@example.test',
            'shipping_address' => [
                'line1' => 'خیابان آزادی ۱۲',
                'city' => 'تهران',
                'postal_code' => '1234564567',
                'country' => 'IR',
            ],
        ], null, $host, ['Idempotency-Key' => 'panel-order-key'])->assertCreated()->json('order');

        $this->tenantRequest('get', '/api/v1/store/orders', token: $token)
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $checkout['id'])
            ->assertJsonPath('orders.0.customer_name', 'مشتری آزمون')
            ->assertJsonPath('orders.0.items.0.sku', 'panel-order-sku');

        $this->tenantRequest('get', '/api/v1/store/orders/'.$checkout['id'], token: $token)
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::PendingPayment->value)
            ->assertJsonCount(1, 'order.items')
            ->assertJsonPath('order.payment.status', 'pending');

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout['id'].'/cancel', token: $token)
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Cancelled->value);

        $variant = ProductVariant::withoutGlobalScopes()->findOrFail($variant['id']);
        $this->assertEquals(5, $variant->stock_quantity);
    }

    public function test_non_owner_role_cannot_create_or_modify_protected_catalog_resources(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::OrderOperator);

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'ویرایشگر نامعتبر',
            'status' => 'draft',
        ], $token)->assertForbidden();

        $product = Product::factory()->for($tenant)->create(['status' => 'draft']);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id, [
            'status' => 'active',
        ], $token)->assertForbidden();
    }

    public function test_cross_tenant_access_remains_denied(): void
    {
        [$tenantA, , , $tokenA] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        [$tenantB, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $productA = Product::factory()->for($tenantA)->create(['status' => 'draft']);

        $this->tenantRequest('get', '/api/v1/store/products/'.$productA->id, token: $tokenB)
            ->assertNotFound();

        $this->tenantRequest('patch', '/api/v1/store/products/'.$productA->id, [
            'status' => 'active',
        ], $tokenB)->assertNotFound();
    }

    public function test_api_errors_never_expose_storage_keys_or_debug_details(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'invalid_field' => 'no value',
        ], $token);

        $response->assertUnprocessable();
        $this->assertNotEmpty($response->json('request_id'));
        $this->assertNotEmpty($response->json('errors'));
        $this->assertStringNotContainsString('storage_key', $response->getContent());
        $this->assertStringNotContainsString('debug', $response->getContent());
        $this->assertStringNotContainsString('secret', $response->getContent());
    }

    public function test_user_can_register_via_session(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-1.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create();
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

        $this->withHeaders(['X-Store-Api-Key' => $plainKey, 'Host' => $domain->host])
            ->post('/api/v1/store/register', [
                'slug' => 'test-store',
                'store_name' => 'Test Store',
                'manager_first_name' => 'Test',
                'manager_last_name' => 'User',
                'email' => 'register@example.test',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ])->assertOk()
            ->assertJsonPath('user.email', 'register@example.test');

        $this->assertDatabaseHas('users', ['email' => 'register@example.test']);
        $this->assertDatabaseHas('tenants', ['name' => 'Test Store']);
        $this->assertDatabaseHas('stores', ['name' => 'Test Store']);
        $this->assertDatabaseHas('domains', ['host' => 'store-1.test']);
    }

    public function test_user_can_login_and_logout_via_session(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $panelHost = 'panel.'.$tenant->slug.'.'.rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $this->setUpGatewayForTenant($tenant);

        // Login
        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $panelHost, ['X-Store-Api-Key' => $apiKey]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.email', $user->email);

        // Logout
        $logoutResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/logout', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $apiKey]);

        $logoutResponse->assertNoContent();
    }

    public function test_user_can_request_password_reset(): void
    {
        $user = User::factory()->create();

        $this->post('/api/v1/forgot-password', [
            'email' => $user->email,
        ])->assertStatus(202);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => mb_strtolower($user->email)]);
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-secret')]);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => mb_strtolower($user->email)],
            ['token' => 'valid-token-123', 'created_at' => now()]
        );

        $this->post('/api/v1/reset-password', [
            'email' => $user->email,
            'token' => 'valid-token-123',
            'password' => 'NewSecret1!',
            'password_confirmation' => 'NewSecret1!',
        ])->assertNoContent();

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => mb_strtolower($user->email)]);
    }
}
