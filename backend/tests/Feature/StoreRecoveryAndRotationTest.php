<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\GatewayTestHelper;
use Tests\TestCase;

class StoreRecoveryAndRotationTest extends TestCase
{
    use GatewayTestHelper, RefreshDatabase;

    #[Test]
    public function recovery_requires_valid_credentials_and_tenant_membership(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'recovery-tenant']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'recovery-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/store/auth/recover', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host);

        $response->assertOk()
            ->assertJsonStructure(['message', 'api_key', 'tenant' => ['id', 'slug', 'name']]);
    }

    #[Test]
    public function recovery_rejects_invalid_credentials(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'recovery-fail']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'recovery-fail.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/recover', $tenant, [
            'email' => $user->email,
            'password' => 'wrong',
        ], null, $domain->host)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function recovery_invalidates_previous_api_keys(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'recovery-invalidate']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'recovery-invalidate.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $oldPlainKey = 'sk_old_'.bin2hex(random_bytes(16));
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Old Key',
            'key_hash' => ApiKey::hashKey($oldPlainKey),
            'key_prefix' => substr($oldPlainKey, 0, 16),
            'scopes' => ['public_read'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/recover', $tenant, [
            'email' => $user->email,
            'password' => 'secret',
        ], null, $domain->host)
            ->assertOk();

        $this->assertFalse(ApiKey::where('key_prefix', substr($oldPlainKey, 0, 16))->first()->is_active);
    }

    #[Test]
    public function recovery_scopes_to_resolved_tenant(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'recovery-a']);
        $domainA = Domain::factory()->for($tenantA)->active()->create(['host' => 'recovery-a.beta-bos.test']);
        Store::factory()->for($tenantA)->create();
        $userA = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenantA)->for($userA, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $tenantB = Tenant::factory()->create(['slug' => 'recovery-b']);
        $domainB = Domain::factory()->for($tenantB)->active()->create(['host' => 'recovery-b.beta-bos.test']);
        Store::factory()->for($tenantB)->create();
        $userB = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenantB)->for($userB, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $this->setUpGatewayForTenant($tenantA);
        $this->setUpGatewayForTenant($tenantB);

        $this->gatewayRequest('POST', '/api/v1/store/auth/recover', $tenantA, [
            'email' => $userB->email,
            'password' => 'secret',
        ], null, $domainA->host)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function rotation_requires_current_api_key_and_returns_new_key(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'rotation-tenant']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'rotation-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $oldPlainKey = 'sk_old_'.bin2hex(random_bytes(16));
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Old Key',
            'key_hash' => ApiKey::hashKey($oldPlainKey),
            'key_prefix' => substr($oldPlainKey, 0, 16),
            'scopes' => ['public_read'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('POST', '/api/v1/store/auth/rotate', $tenant, [
            'current_api_key' => $oldPlainKey,
        ], null, $domain->host, ['X-Store-Api-Key' => $oldPlainKey]);

        $response->assertOk()
            ->assertJsonStructure(['message', 'api_key', 'tenant' => ['id', 'slug', 'name']]);

        $this->assertFalse(ApiKey::where('key_prefix', substr($oldPlainKey, 0, 16))->first()->is_active);
    }

    #[Test]
    public function rotation_rejects_invalid_current_key(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'rotation-reject']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'rotation-reject.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('POST', '/api/v1/store/auth/rotate', $tenant, [
            'current_api_key' => 'sk_invalid',
        ], null, $domain->host, ['X-Store-Api-Key' => 'sk_invalid'])
            ->assertUnauthorized();
    }

    #[Test]
    public function rotation_scopes_to_resolved_tenant(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'rotation-a']);
        $domainA = Domain::factory()->for($tenantA)->active()->create(['host' => 'rotation-a.beta-bos.test']);
        Store::factory()->for($tenantA)->create();
        $userA = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenantA)->for($userA, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $tenantB = Tenant::factory()->create(['slug' => 'rotation-b']);
        $domainB = Domain::factory()->for($tenantB)->active()->create(['host' => 'rotation-b.beta-bos.test']);
        Store::factory()->for($tenantB)->create();
        $userB = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenantB)->for($userB, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $keyB = 'sk_b_'.bin2hex(random_bytes(16));
        ApiKey::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Key B',
            'key_hash' => ApiKey::hashKey($keyB),
            'key_prefix' => substr($keyB, 0, 16),
            'scopes' => ['public_read'],
            'is_active' => true,
            'created_by' => $userB->id,
        ]);

        $this->setUpGatewayForTenant($tenantA);
        $this->setUpGatewayForTenant($tenantB);

        $this->gatewayRequest('POST', '/api/v1/store/auth/rotate', $tenantA, [
            'current_api_key' => $keyB,
        ], null, $domainA->host, ['X-Store-Api-Key' => $keyB])
            ->assertUnauthorized();
    }

    #[Test]
    public function docs_endpoint_returns_openapi_spec(): void
    {
        $this->get('/api/v1/docs/openapi')
            ->assertOk()
            ->assertJsonStructure(['openapi', 'info', 'paths']);
    }
}
