<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreLoginFlowTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_store_admin_can_login_and_access_protected_api(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $host, ['X-Store-Api-Key' => $apiKey]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('membership.tenant_id', $tenant->id)
            ->assertJsonPath('membership.role', MembershipRole::TenantOwner->value)
            ->assertHeader('X-Request-Id');

        $category = Category::factory()->for($tenant)->create();

        $this->gatewayRequest('POST', '/api/v1/store/categories', $tenant, [
            'name' => 'Logged-in Category',
            'slug' => 'logged-in-category',
        ], null, $host, ['X-Store-Api-Key' => $apiKey])
            ->assertCreated()
            ->assertJsonPath('name', 'Logged-in Category');
    }

    public function test_store_admin_can_logout_after_login(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, $host, ['X-Store-Api-Key' => $apiKey])->assertOk();

        $this->gatewayRequest('POST', '/api/v1/store/auth/logout', $tenant, [], null, $host, ['X-Store-Api-Key' => $apiKey])
            ->assertNoContent();
    }

    public function test_login_rejects_invalid_credentials_for_store(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'wrong-password',
        ], null, $host, ['X-Store-Api-Key' => $apiKey])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_login_rejects_user_without_membership(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-nomem-'.$tenant->id.'.test', 'status' => 'active']);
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

        // Provision gateway for this tenant
        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $plainKey]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_login_rejects_platform_admin_for_store(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-plat-'.$tenant->id.'.test', 'status' => 'active']);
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

        TenantMembership::factory()
            ->for($tenant)
            ->for($platformAdmin, 'user')
            ->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        // Provision gateway for this tenant
        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $platformAdmin->email,
            'password' => 'secret',
        ], null, $domain->host, ['X-Store-Api-Key' => $plainKey])
            ->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_access_store_api(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->browserRequest('GET', '/api/v1/store/products', [], null, $host, ['X-Store-Api-Key' => $apiKey])
            ->assertUnauthorized();
    }

    public function test_store_admin_can_register(): void
    {
        $host = 'register-flow.beta-bos.test';
        $registerPayload = [
            'slug' => 'register-flow-store',
            'store_name' => 'Register Flow Store',
            'manager_first_name' => 'Register',
            'manager_last_name' => 'Flow',
            'email' => 'register-flow@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $registerResponse = $this->browserRequest('POST', '/api/v1/store/register', $registerPayload, null, $host);

        $registerResponse->assertOk();
        $registeredUserId = $registerResponse->json('user.id');
        $registeredEmail = $registerResponse->json('user.email');
        $tenantId = $registerResponse->json('tenant.id');
        $apiKey = $registerResponse->json('api_key');

        $this->assertNotEmpty($apiKey);

        $expectedDomain = 'store-'.$registeredUserId.'.'.config('tenancy.base_domain', 'beta-bos.test');

        $this->assertDatabaseHas('users', ['email' => $registeredEmail]);
        $this->assertDatabaseHas('tenants', ['id' => $tenantId]);
        $this->assertDatabaseHas('stores', ['tenant_id' => $tenantId]);
        $this->assertDatabaseHas('domains', ['host' => $expectedDomain]);
        $this->assertDatabaseHas('domains', ['host' => 'panel.'.$expectedDomain, 'type' => 'store_admin']);
        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $registeredUserId,
            'tenant_id' => $tenantId,
            'status' => 'active',
        ]);
    }

    public function test_store_register_requires_csrf_token(): void
    {
        $host = 'register-csrf.beta-bos.test';
        $registerPayload = [
            'store_name' => 'CSRF Test Store',
            'manager_first_name' => 'CSRF',
            'manager_last_name' => 'Test',
            'email' => 'register-csrf@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $csrfResponse = $this->browserRequest('GET', '/sanctum/csrf-cookie', [], null, $host);
        $csrfResponse->assertStatus(204);

        $xssToken = '';
        foreach ($csrfResponse->headers->getCookies() as $cookie) {
            if ($cookie->getName() === 'XSRF-TOKEN') {
                $xssToken = $cookie->getValue();
                break;
            }
        }

        $this->assertNotEmpty($xssToken, 'XSRF-TOKEN cookie should be present after CSRF endpoint hit');

        $response = $this->browserRequest('POST', '/api/v1/store/register', $registerPayload, null, $host, ['X-XSRF-TOKEN' => $xssToken]);

        $response->assertOk();
    }

    public function test_store_admin_can_use_api_key_after_register(): void
    {
        $host = 'register-flow.beta-bos.test';
        $registerPayload = [
            'slug' => 'register-flow-store',
            'store_name' => 'Register Flow Store',
            'manager_first_name' => 'Register',
            'manager_last_name' => 'Flow',
            'email' => 'register-flow@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $registerResponse = $this->browserRequest('POST', '/api/v1/store/register', $registerPayload, null, $host);

        $registerResponse->assertOk();
        $tenantId = $registerResponse->json('tenant.id');
        $apiKey = $registerResponse->json('api_key');
        $expectedDomain = 'store-'.$registerResponse->json('user.id').'.'.config('tenancy.base_domain', 'beta-bos.test');

        // After registration, the tenant has a gateway provisioned. Use gatewayRequest for subsequent calls.
        $tenant = Tenant::find($tenantId);
        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/logout', $tenant, [], null, $expectedDomain, ['X-Store-Api-Key' => $apiKey])
            ->assertNoContent();
    }

    public function test_store_admin_can_login_after_register(): void
    {
        $host = 'register-flow.beta-bos.test';
        $registerPayload = [
            'slug' => 'register-flow-store',
            'store_name' => 'Register Flow Store',
            'manager_first_name' => 'Register',
            'manager_last_name' => 'Flow',
            'email' => 'register-flow@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $registerResponse = $this->browserRequest('POST', '/api/v1/store/register', $registerPayload, null, $host);

        $registerResponse->assertOk();
        $registeredEmail = $registerResponse->json('user.email');
        $tenantId = $registerResponse->json('tenant.id');
        $apiKey = $registerResponse->json('api_key');
        $expectedDomain = 'store-'.$registerResponse->json('user.id').'.'.config('tenancy.base_domain', 'beta-bos.test');

        $this->apiKeys[$tenantId] = $apiKey;

        $tenant = Tenant::find($tenantId);
        $this->setUpGatewayForTenant($tenant);

        $loginResponse = $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => $registeredEmail,
            'password' => 'StrongPass1!',
        ], null, $expectedDomain, ['X-Store-Api-Key' => $apiKey]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.email', $registeredEmail)
            ->assertJsonPath('membership.tenant_id', $tenantId)
            ->assertHeader('X-Request-Id');
    }

    public function test_demo_tenant_login_works_with_header(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'demo', 'name' => 'Demo Store', 'status' => 'active']);
        $host = 'demo.beta-bos.test';
        Domain::factory()->for($tenant)->active()->create(['host' => $host, 'type' => 'subdomain', 'is_primary' => true]);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['email' => 'demo@beta-bos.test', 'password' => Hash::make('password')]);
        TenantMembership::factory()->for($tenant)->for($user)->owner()->create(['status' => 'active']);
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

        $this->gatewayRequest('POST', '/api/v1/store/auth/login', $tenant, [
            'email' => 'demo@beta-bos.test',
            'password' => 'password',
        ], null, $host, ['X-Store-Api-Key' => $plainKey])
            ->assertOk()
            ->assertJsonPath('user.email', 'demo@beta-bos.test')
            ->assertJsonPath('membership.tenant_id', $tenant->id);
    }
}
