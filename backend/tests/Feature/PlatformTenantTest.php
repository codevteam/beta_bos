<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class PlatformTenantTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private string $platformHost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->platformHost = config('tenancy.platform_admin_host', 'admin.beta-bos.test');
    }

    public function test_platform_admin_can_create_a_tenant_with_owner_and_subdomain(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;
        $owner = User::factory()->create();

        $response = $this->withServerVariables([
            'HTTP_HOST' => $this->platformHost,
            'SERVER_NAME' => $this->platformHost,
        ])->postJson('/api/v1/platform/tenants', [
            'slug' => 'shop1',
            'name' => 'Shop One',
            'owner_email' => $owner->email,
            'store_name' => 'Shop One Store',
        ], $this->authHeader($token));

        $response->assertCreated()
            ->assertJsonPath('tenant.slug', 'shop1')
            ->assertJsonPath('owner.email', $owner->email);

        $this->assertDatabaseHas('tenants', ['slug' => 'shop1', 'status' => 'active']);
        $this->assertDatabaseHas('stores', ['name' => 'Shop One Store']);
        $this->assertDatabaseHas('domains', [
            'host' => 'shop1.'.config('tenancy.base_domain'),
            'type' => 'subdomain',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => Tenant::where('slug', 'shop1')->value('id'),
            'user_id' => $owner->id,
            'role' => 'tenant_owner',
            'status' => 'active',
        ]);
        // The creation is audited.
        $this->assertDatabaseHas('audit_logs', ['event' => 'tenant.created']);
    }

    public function test_non_admin_cannot_create_tenants(): void
    {
        // A normal user with no platform-admin flag.
        $user = User::factory()->create(['is_platform_admin' => false]);
        $token = $user->createToken('test')->plainTextToken;

        $this->withServerVariables([
            'HTTP_HOST' => $this->platformHost,
            'SERVER_NAME' => $this->platformHost,
        ])->postJson('/api/v1/platform/tenants', [
            'slug' => 'shop2', 'name' => 'Shop Two',
            'owner_email' => 'x@example.test', 'store_name' => 'Shop Two',
        ], $this->authHeader($token))
            ->assertForbidden();
    }

    public function test_tenant_creation_requires_existing_owner_user(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;

        $this->withServerVariables([
            'HTTP_HOST' => $this->platformHost,
            'SERVER_NAME' => $this->platformHost,
        ])->postJson('/api/v1/platform/tenants', [
            'slug' => 'shop3', 'name' => 'Shop Three',
            'owner_email' => 'ghost@example.test', 'store_name' => 'Shop Three',
        ], $this->authHeader($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('owner_email');
    }

    public function test_slug_must_be_unique(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $token = $admin->createToken('test')->plainTextToken;
        $owner = User::factory()->create();
        Tenant::factory()->create(['slug' => 'taken']);

        $this->withServerVariables([
            'HTTP_HOST' => $this->platformHost,
            'SERVER_NAME' => $this->platformHost,
        ])->postJson('/api/v1/platform/tenants', [
            'slug' => 'taken', 'name' => 'Dup',
            'owner_email' => $owner->email, 'store_name' => 'Dup Store',
        ], $this->authHeader($token))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }
}
