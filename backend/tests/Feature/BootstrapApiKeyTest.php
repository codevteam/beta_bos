<?php

namespace Tests\Feature;

use App\Models\ApiKey;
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

        $this->withHeaders(['X-Store-Api-Key' => $apiKey, 'Host' => $panelHost])
            ->getJson('http://'.$panelHost.'/api/v1/store/info')
            ->assertOk()
            ->assertJsonPath('slug', $tenant->slug)
            ->assertJsonPath('name', $tenant->name);
    }

    public function test_store_info_rejects_invalid_api_key_from_panel_host(): void
    {
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        $this->withHeaders(['X-Store-Api-Key' => 'invalid-key', 'Host' => $panelHost])
            ->getJson('http://'.$panelHost.'/api/v1/store/info')
            ->assertUnauthorized();
    }

    public function test_store_info_rejects_revoked_api_key_from_panel_host(): void
    {
        [$tenant, , , , $apiKey] = $this->setUpTenantMember();
        $panelHost = config('tenancy.store_admin_host', 'panel.beta-bos.test');

        $apiKeyModel = ApiKey::where('key_prefix', substr($apiKey, 0, 16))->first();
        $apiKeyModel->update(['is_active' => false]);

        $this->withHeaders(['X-Store-Api-Key' => $apiKey, 'Host' => $panelHost])
            ->getJson('http://'.$panelHost.'/api/v1/store/info')
            ->assertUnauthorized();
    }
}
