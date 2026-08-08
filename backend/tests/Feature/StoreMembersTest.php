<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreMembersTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_invite_existing_user_as_member(): void
    {
        [$tenant, $owner, , $token] = $this->setUpTenantMember();
        $invitee = User::factory()->create();

        $this->tenantRequest('post', '/api/v1/store/members', [
            'email' => $invitee->email,
            'role' => 'store_manager',
        ], $token)->assertCreated()
            ->assertJsonPath('user_email', $invitee->email)
            ->assertJsonPath('role', 'store_manager')
            ->assertJsonPath('status', 'active');

        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $tenant->id,
            'user_id' => $invitee->id,
            'role' => 'store_manager',
            'status' => 'active',
        ]);
    }

    public function test_owner_can_invite_nonexistent_user_creates_pending_membership(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/members', [
            'email' => 'newperson@example.test',
            'role' => 'content_editor',
        ], $token)->assertCreated()
            ->assertJsonPath('status', 'pending');

        $this->assertDatabaseHas('users', ['email' => 'newperson@example.test']);
        $this->assertDatabaseHas('tenant_memberships', [
            'role' => 'content_editor',
            'status' => 'pending',
        ]);
    }

    public function test_cannot_invite_same_user_twice(): void
    {
        [, , , $token] = $this->setUpTenantMember();
        $invitee = User::factory()->create();

        $this->tenantRequest('post', '/api/v1/store/members', [
            'email' => $invitee->email, 'role' => 'order_operator',
        ], $token)->assertCreated();

        $this->tenantRequest('post', '/api/v1/store/members', [
            'email' => $invitee->email, 'role' => 'order_operator',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_last_owner_cannot_be_demoted(): void
    {
        [, , $membership, $token] = $this->setUpTenantMember();

        $this->tenantRequest('patch', '/api/v1/store/members/'.$membership->id, [
            'role' => 'store_manager',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_manager_cannot_invite_members(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::StoreManager);
        $invitee = User::factory()->create();

        $this->tenantRequest('post', '/api/v1/store/members', [
            'email' => $invitee->email, 'role' => 'order_operator',
        ], $token)->assertForbidden();
    }

    public function test_member_of_other_tenant_cannot_list_members(): void
    {
        // Tenant A resolved from host.
        $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        // Tenant B member holds a token but hits A's host.
        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('get', '/api/v1/store/members', token: $tokenB, host: $hostA)
            ->assertForbidden();
    }
}
