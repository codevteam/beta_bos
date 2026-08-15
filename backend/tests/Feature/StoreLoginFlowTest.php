<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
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
        [$tenant, $user] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $loginResponse = $this->post("http://{$host}/api/v1/store/auth/login", [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $loginResponse->assertOk()
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('membership.tenant_id', $tenant->id)
            ->assertJsonPath('membership.role', MembershipRole::TenantOwner->value)
            ->assertHeader('X-Request-Id');

        $category = Category::factory()->for($tenant)->create();

        $this->post("http://{$host}/api/v1/store/categories", [
            'name' => 'Logged-in Category',
            'slug' => 'logged-in-category',
        ])->assertCreated()
            ->assertJsonPath('name', 'Logged-in Category');
    }

    public function test_store_admin_can_logout_after_login(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->post("http://{$host}/api/v1/store/auth/login", [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->post("http://{$host}/api/v1/store/auth/logout")
            ->assertNoContent();
    }

    public function test_login_rejects_invalid_credentials_for_store(): void
    {
        [$tenant, $user] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->postJson("http://{$host}/api/v1/store/auth/login", [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_login_rejects_user_without_membership(): void
    {
        $tenant = Tenant::factory()->create();
        $domain = Domain::factory()->for($tenant)->create(['host' => 'store-nomem-'.$tenant->id.'.test', 'status' => 'active']);
        Store::factory()->for($tenant)->create();

        $user = User::factory()->create(['password' => Hash::make('secret')]);

        $response = $this->postJson('http://'.$domain->host.'/api/v1/store/auth/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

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

        TenantMembership::factory()
            ->for($tenant)
            ->for($platformAdmin, 'user')
            ->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $this->postJson('http://'.$domain->host.'/api/v1/store/auth/login', [
            'email' => $platformAdmin->email,
            'password' => 'secret',
        ])->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_access_store_api(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        $this->withHeaders(['Host' => $host])
            ->getJson('/api/v1/store/products')
            ->assertUnauthorized();
    }

    public function test_register_then_logout_then_login_flow(): void
    {
        $host = 'register-flow.beta-bos.test';
        $registerPayload = [
            'store_name' => 'Register Flow Store',
            'manager_first_name' => 'Register',
            'manager_last_name' => 'Flow',
            'email' => 'register-flow@example.test',
            'password' => 'StrongPass1!',
            'password_confirmation' => 'StrongPass1!',
        ];

        $registerResponse = $this->withHeaders(['Host' => $host])
            ->post('http://'.$host.'/api/v1/store/register', $registerPayload);

        $registerResponse->assertOk();
        $registeredUserId = $registerResponse->json('user.id');
        $registeredEmail = $registerResponse->json('user.email');
        $tenantId = $registerResponse->json('membership.tenant_id');

        $expectedDomain = 'store-'.$registeredUserId.'.'.config('tenancy.base_domain', 'beta-bos.test');

        $this->assertDatabaseHas('users', ['email' => $registeredEmail]);
        $this->assertDatabaseHas('tenants', ['id' => $tenantId]);
        $this->assertDatabaseHas('stores', ['tenant_id' => $tenantId]);
        $this->assertDatabaseHas('domains', ['host' => $expectedDomain]);
        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $registeredUserId,
            'tenant_id' => $tenantId,
            'status' => 'active',
        ]);

        $this->post('http://'.$expectedDomain.'/api/v1/store/auth/logout')
            ->assertNoContent();

        $loginResponse = $this->post('http://'.$expectedDomain.'/api/v1/store/auth/login', [
            'email' => $registeredEmail,
            'password' => 'StrongPass1!',
        ]);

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

        $this->withHeaders(['X-Tenant-Host' => $host])
            ->postJson('http://127.0.0.1:8000/api/v1/store/auth/login', [
                'email' => 'demo@beta-bos.test',
                'password' => 'password',
            ])->assertOk()
            ->assertJsonPath('user.email', 'demo@beta-bos.test')
            ->assertJsonPath('membership.tenant_id', $tenant->id);
    }
}
