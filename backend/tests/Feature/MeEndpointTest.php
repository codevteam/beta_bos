<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class MeEndpointTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_authenticated_user_can_fetch_their_identity_and_memberships(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();

        $this->getJson('/api/v1/me', $this->authHeader($token))
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('is_platform_admin', false)
            ->assertJsonPath('memberships.0.role', 'tenant_owner')
            ->assertJsonPath('memberships.0.tenant_slug', $tenant->slug);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_platform_admin_is_flagged_without_memberships(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/me', $this->authHeader($token))
            ->assertOk()
            ->assertJsonPath('is_platform_admin', true)
            ->assertJsonPath('memberships', []);
    }
}
