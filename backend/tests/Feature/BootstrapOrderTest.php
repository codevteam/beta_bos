<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class BootstrapOrderTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_store_info_requires_api_key_before_tenant_resolution(): void
    {
        $tenant = Tenant::factory()->create();
        Domain::factory()->for($tenant)->active()->create([
            'host' => $tenant->slug.'.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenant)->create();

        $this->getJson('http://'.$tenant->slug.'.beta-bos.test/api/v1/store/info')
            ->assertUnauthorized();
    }

    public function test_store_info_accepts_valid_api_key_from_any_host(): void
    {
        [$tenantA, , , , $apiKeyA] = $this->setUpTenantMember();

        $this->withHeaders(['X-Store-Api-Key' => $apiKeyA])
            ->getJson('http://unknown.beta-bos.test/api/v1/store/info')
            ->assertOk()
            ->assertJsonPath('slug', $tenantA->slug);
    }

    public function test_store_routes_enforce_tenant_api_key_match(): void
    {
        [$tenantA, $userA, , , $apiKeyA] = $this->setUpTenantMember();
        $tenantB = Tenant::factory()->create();
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $tenantB->slug.'.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantB)->create();

        $this->withHeaders(['X-Store-Api-Key' => $apiKeyA])
            ->actingAs($userA)
            ->getJson('http://'.$tenantB->slug.'.beta-bos.test/api/v1/store/products')
            ->assertForbidden();
    }

    public function test_me_does_not_leak_tenant_without_auth(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_session_cannot_bypass_tenant_resolution(): void
    {
        [$tenant, $user, , $token, $apiKey] = $this->setUpTenantMember();

        $this->withHeaders(['Authorization' => 'Bearer '.$token, 'X-Store-Api-Key' => $apiKey])
            ->getJson('http://unknown.beta-bos.test/api/v1/store/products')
            ->assertNotFound();
    }
}
