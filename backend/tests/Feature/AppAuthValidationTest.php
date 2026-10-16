<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class AppAuthValidationTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_store_info_validates_api_key_and_returns_slug(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('id', $tenant->id)
            ->assertJsonPath('slug', $tenant->slug)
            ->assertJsonPath('name', $tenant->name);
    }

    public function test_store_info_rejects_invalid_api_key(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => 'invalid-key'])
            ->assertUnauthorized();
    }

    public function test_store_info_rejects_revoked_api_key(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();

        $apiKeyModel = ApiKey::where('key_prefix', substr($apiKey, 0, 16))->first();
        $apiKeyModel->update(['is_active' => false]);

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $apiKey])
            ->assertUnauthorized();
    }

    public function test_api_key_must_match_resolved_tenant(): void
    {
        [$tenantA, $userA, , , $apiKeyA] = $this->setUpTenantMember();
        $tenantB = Tenant::factory()->create();
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $tenantB->slug.'.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantB)->create();

        // Provision gateway for tenantB
        $this->setUpGatewayForTenant($tenantB);

        $this->gatewayRequest('GET', '/api/v1/store/products', $tenantB, [], null, $tenantB->slug.'.beta-bos.test', ['X-Store-Api-Key' => $apiKeyA])
            ->assertUnauthorized();
    }
}
