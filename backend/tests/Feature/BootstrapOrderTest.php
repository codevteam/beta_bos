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

        // Direct browser request without gateway auth should be rejected (401)
        $response = $this->browserRequest('get', '/api/v1/store/info', [], null, $tenant->slug.'.beta-bos.test');
        $response->assertUnauthorized();
    }

    public function test_store_info_accepts_valid_api_key_from_any_host(): void
    {
        [$tenantA, , , , $apiKeyA] = $this->setUpTenantMember();
        $host = $tenantA->slug.'.beta-bos.test';

        $this->setUpGatewayForTenant($tenantA);

        $this->gatewayRequest('GET', '/api/v1/store/info', $tenantA, [], null, $host, ['X-Store-Api-Key' => $apiKeyA])
            ->assertOk()
            ->assertJsonPath('slug', $tenantA->slug);
    }

    public function test_store_routes_enforce_tenant_api_key_match(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        $tenantB = Tenant::factory()->create();
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $tenantB->slug.'.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenantB)->create();

        $this->setUpGatewayForTenant($tenantA);
        $this->setUpGatewayForTenant($tenantB);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenantA, [], $tokenA, $tenantB->slug.'.beta-bos.test', ['X-Store-Api-Key' => $apiKeyA]);

        $response->assertForbidden();
    }

    public function test_me_does_not_leak_tenant_without_auth(): void
    {
        $host = 'unknown.beta-bos.test';
        $response = $this->browserRequest('get', '/api/v1/me', [], null, $host);
        $response->assertUnauthorized();
    }

    public function test_session_cannot_bypass_tenant_resolution(): void
    {
        [$tenant, $user, , $token, $apiKey] = $this->setUpTenantMember();

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, 'unknown.beta-bos.test', [
            'Authorization' => 'Bearer '.$token,
            'X-Store-Api-Key' => $apiKey,
        ]);

        $response->assertNotFound();
    }
}
