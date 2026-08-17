<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class SessionGatingTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_me_returns_user_for_valid_session(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $this->getJson('/api/v1/me', $this->authHeader($token))
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    public function test_me_does_not_leak_tenant_for_platform_admin(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $this->getJson('/api/v1/me', $this->authHeader($token))
            ->assertOk()
            ->assertJsonPath('is_platform_admin', true)
            ->assertJsonMissing(['current_tenant']);
    }

    public function test_session_cannot_bypass_tenant_resolution(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('http://unknown.beta-bos.test/api/v1/store/products')
            ->assertNotFound();
    }
}
