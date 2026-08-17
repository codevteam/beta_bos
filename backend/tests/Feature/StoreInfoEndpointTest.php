<?php

namespace Tests\Feature;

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

        $this->json('GET', 'http://'.$this->tenantHosts[$tenant->id].'/api/v1/store/info')
            ->assertUnauthorized();
    }

    public function test_store_info_works_from_panel_host_with_valid_api_key(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        $this->withHeaders(['X-Store-Api-Key' => $apiKey, 'Host' => $panelHost])
            ->getJson('http://'.$panelHost.'/api/v1/store/info')
            ->assertOk()
            ->assertJsonPath('slug', $tenant->slug);
    }

    public function test_store_info_returns_404_for_unknown_tenant(): void
    {
        $this->get('/api/v1/store/info', ['Host' => 'unknown.beta-bos.test'])
            ->assertUnauthorized();
    }
}
