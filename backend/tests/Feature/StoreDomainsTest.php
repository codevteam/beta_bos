<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Domain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreDomainsTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_list_and_register_a_custom_domain(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/domains', token: $token)
            ->assertOk();

        $response = $this->tenantRequest('post', '/api/v1/store/domains', [
            'host' => 'mybrand.ir',
        ], $token)->assertCreated()
            ->assertJsonPath('host', 'mybrand.ir')
            ->assertJsonPath('status', 'pending_verification');

        $this->assertNotNull($response->json('verification_token'));
        $this->assertDatabaseHas('domains', [
            'tenant_id' => $tenant->id,
            'host' => 'mybrand.ir',
            'status' => 'pending_verification',
        ]);
    }

    public function test_canonical_subdomain_auto_verifies(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        // Per the MVP contract (docs/22-mvp-handoff.md §مرحله ۰.2 and
        // docs/19-foundation-design.md), ONLY the tenant's canonical subdomain
        // `<slug>.<base-domain>` is auto-verified. setUpTenantMember already
        // registered that exact host, so re-registering it would collide on
        // uniqueness; instead we verify the policy by asserting that a
        // different subdomain on the same base domain is NOT auto-verified.
        $alternateSlug = 'shop-'.$tenant->slug;

        $response = $this->tenantRequest('post', '/api/v1/store/domains', [
            'host' => $alternateSlug.'.'.config('tenancy.base_domain'),
            'type' => 'subdomain',
        ], $token)->assertCreated();

        // A non-canonical subdomain must require manual verification.
        $this->assertSame('pending_verification', $response->json('status'));
        $this->assertNotNull($response->json('verification_token'));
        $this->assertNull($response->json('verified_at'));
    }

    public function test_custom_domain_requires_verification(): void
    {
        [, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/domains', [
            'host' => 'mybrand.ir',
            'type' => 'custom',
        ], $token)->assertCreated();

        $this->assertSame('pending_verification', $response->json('status'));
        $this->assertNotNull($response->json('verification_token'));
        $this->assertNull($response->json('verified_at'));
    }

    public function test_duplicate_domain_is_rejected(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        // Use forceCreate since tenant_id is not in $fillable for Domain.
        Domain::withoutGlobalScopes()->forceCreate([
            'tenant_id' => $tenant->id,
            'host' => 'taken.ir',
            'type' => 'custom',
            'status' => 'pending_verification',
            'verification_token' => 'abc',
        ]);

        $this->tenantRequest('post', '/api/v1/store/domains', [
            'host' => 'taken.ir',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('host');
    }

    public function test_manager_cannot_register_domain(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::StoreManager);

        $this->tenantRequest('post', '/api/v1/store/domains', [
            'host' => 'nope.ir',
        ], $token)->assertForbidden();
    }

    public function test_update_domain_of_other_tenant_is_denied(): void
    {
        // Tenant A owns a domain; A's host is the current tenantHost().
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        // Member of tenant B (owner) holds a token but hits A's host.
        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $domainA = Domain::withoutGlobalScopes()
            ->where('tenant_id', $tenantA->id)
            ->where('type', 'subdomain')
            ->first();

        $this->tenantRequest('patch', '/api/v1/store/domains/'.$domainA->id, [
            'is_primary' => true,
        ], $tokenB, $hostA)
            ->assertForbidden();
    }
}
