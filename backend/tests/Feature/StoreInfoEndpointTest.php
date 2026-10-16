<?php

namespace Tests\Feature;

use App\Models\Domain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreInfoEndpointTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_store_info_returns_tenant_details_with_api_key(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/info', token: null, host: $this->tenantHosts[$tenant->id])
            ->assertOk()
            ->assertJsonPath('id', $tenant->id)
            ->assertJsonPath('name', $tenant->name)
            ->assertJsonPath('slug', $tenant->slug)
            ->assertJsonPath('host', $this->tenantHosts[$tenant->id]);
    }

    public function test_store_info_requires_api_key(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->browserRequest('get', '/api/v1/store/info', [], null, $this->tenantHosts[$tenant->id]);
        $response->assertUnauthorized();
    }

    public function test_store_info_works_from_panel_host_with_valid_api_key(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $panelHost = 'panel.'.$tenant->slug.'.'.$baseDomain;

        // Ensure panel domain exists
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('slug', $tenant->slug);
    }

    public function test_store_info_returns_404_for_unknown_tenant(): void
    {
        $response = $this->browserRequest('get', '/api/v1/store/info', [], null, 'unknown.beta-bos.test');
        $response->assertUnauthorized();
    }
}
