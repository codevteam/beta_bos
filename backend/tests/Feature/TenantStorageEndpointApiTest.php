<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class TenantStorageEndpointApiTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_register_endpoint_without_exposing_secret(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/storage-endpoints', [
            'endpoint_url' => 'https://media.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => str_repeat('s', 32),
        ], $token)->assertCreated()
            ->assertJsonPath('endpoint_url', 'https://media.example.test/bridge')
            ->assertJsonMissing(['secret' => str_repeat('s', 32)]);

        $this->assertDatabaseHas('tenant_storage_endpoints', ['tenant_id' => $tenant->id]);
    }

    public function test_endpoint_rejects_private_or_non_https_url(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/storage-endpoints', [
            'endpoint_url' => 'http://127.0.0.1/bridge',
            'secret' => str_repeat('s', 32),
        ], $token)->assertUnprocessable()->assertJsonValidationErrors('endpoint_url');
    }

    public function test_non_owner_cannot_register_endpoint(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::ContentEditor);

        $this->tenantRequest('post', '/api/v1/store/storage-endpoints', [
            'endpoint_url' => 'https://media.example.test/bridge',
            'secret' => str_repeat('s', 32),
        ], $token)->assertForbidden();
    }
}
