<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_list_and_update_settings(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();
        $host = $this->tenantHost();

        $this->tenantRequest('get', '/api/v1/store/settings', token: $token)
            ->assertOk();

        $this->tenantRequest('patch', '/api/v1/store/settings/contact_email', [
            'value' => ['email' => 'shop@example.test'],
        ], $token)
            ->assertOk()
            ->assertJsonPath('key', 'contact_email')
            ->assertJsonPath('value.email', 'shop@example.test');

        $this->assertDatabaseHas('store_settings', [
            'tenant_id' => $tenant->id,
            'key' => 'contact_email',
        ]);
    }

    public function test_order_operator_cannot_update_settings(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::OrderOperator);

        $this->tenantRequest('patch', '/api/v1/store/settings/foo', [
            'value' => ['a' => 1],
        ], $token)->assertForbidden();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/settings')
            ->assertUnauthorized();
    }

    public function test_member_of_other_tenant_cannot_see_settings(): void
    {
        // Tenant A — its host is the current tenantHost().
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        // Tenant B — its member holds a token but hits tenant A's host.
        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('get', '/api/v1/store/settings', token: $tokenB, host: $hostA)
            ->assertForbidden();
    }
}
