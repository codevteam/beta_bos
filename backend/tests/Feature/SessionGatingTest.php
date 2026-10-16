<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class SessionGatingTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'test-tenant']);
        Domain::factory()->for($tenant)->active()->create(['host' => 'test-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $response = $this->browserRequest('get', '/api/v1/me', [], null, 'test-tenant.beta-bos.test');
        $response->assertUnauthorized();
    }

    public function test_me_returns_user_for_valid_session(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $this->gatewayRequest('GET', '/api/v1/me', $tenant, [], $token, $this->tenantHosts[$tenant->id])
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    public function test_me_does_not_leak_tenant_for_platform_admin(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $tenant = Tenant::factory()->create(['slug' => 'test-tenant']);
        Domain::factory()->for($tenant)->active()->create(['host' => 'test-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/me', $tenant, [], $token, 'test-tenant.beta-bos.test');
        $response->assertOk()
            ->assertJsonPath('is_platform_admin', true)
            ->assertJsonMissing(['current_tenant']);
    }

    public function test_session_cannot_bypass_tenant_resolution(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, 'unknown.beta-bos.test');
        $response->assertNotFound();
    }
}
