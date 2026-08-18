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
use Tests\TestCase;

class StoreRecoveryAndRotationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function recovery_requires_valid_credentials_and_tenant_membership(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'recovery-tenant']);
        $domain = Domain::factory()->for($tenant)->active()->create(['host' => 'recovery-tenant.beta-bos.test']);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('secret')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $response = $this->withHeaders(['Host' => $domain->host])
            ->post('http://'.$domain->host.'/api/v1/store/auth/recover', [
                'email' => $user->email,
                'password' => 'secret',
            ]);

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

        $this->withHeaders(['Host' => $domain->host, 'Accept' => 'application/json'])
            ->post('http://'.$domain->host.'/api/v1/store/auth/recover', [
                'email' => $user->email,
                'password' => 'wrong',
            ])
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

        $this->withHeaders(['Host' => $domain->host])
            ->post('http://'.$domain->host.'/api/v1/store/auth/recover', [
                'email' => $user->email,
                'password' => 'secret',
            ])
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

        $this->withHeaders(['Host' => $domainA->host, 'Accept' => 'application/json'])
            ->post('http://'.$domainA->host.'/api/v1/store/auth/recover', [
                'email' => $userB->email,
                'password' => 'secret',
            ])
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

        $response = $this->withHeaders(['Host' => $domain->host, 'X-Store-Api-Key' => $oldPlainKey])
            ->post('http://'.$domain->host.'/api/v1/store/auth/rotate', [
                'current_api_key' => $oldPlainKey,
            ]);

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

        $this->withHeaders(['Host' => $domain->host, 'X-Store-Api-Key' => 'sk_invalid'])
            ->post('http://'.$domain->host.'/api/v1/store/auth/rotate', [
                'current_api_key' => 'sk_invalid',
            ])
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

        $this->withHeaders(['Host' => $domainA->host, 'X-Store-Api-Key' => $keyB])
            ->post('http://'.$domainA->host.'/api/v1/store/auth/rotate', [
                'current_api_key' => $keyB,
            ])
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
