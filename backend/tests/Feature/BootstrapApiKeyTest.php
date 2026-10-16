<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Domain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class BootstrapApiKeyTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_store_info_works_from_panel_host_with_valid_api_key(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $apiKey])
            ->assertOk()
            ->assertJsonPath('slug', $tenant->slug)
            ->assertJsonPath('name', $tenant->name);
    }

    public function test_store_info_rejects_invalid_api_key_from_panel_host(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $response = $this->browserRequest('get', '/api/v1/store/info', [], null, $panelHost, ['X-Store-Api-Key' => 'invalid-key']);
        $response->assertUnauthorized();
    }

    public function test_store_info_rejects_revoked_api_key_from_panel_host(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        // Create panel domain for the tenant
        Domain::factory()->for($tenant)->active()->create([
            'host' => $panelHost,
            'type' => 'store_admin',
        ]);

        $apiKeyModel = ApiKey::where('key_prefix', substr($apiKey, 0, 16))->first();
        $apiKeyModel->update(['is_active' => false]);

        $this->setUpGatewayForTenant($tenant);

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenant, [], null, $panelHost, ['X-Store-Api-Key' => $apiKey])
            ->assertUnauthorized();
    }
}
