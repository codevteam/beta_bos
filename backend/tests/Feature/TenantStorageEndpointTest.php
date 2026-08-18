<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantStorageEndpoint;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TenantStorageEndpointTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function endpoint_secret_is_encrypted_and_endpoint_is_tenant_scoped(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'media-endpoint-a']);
        Domain::factory()->for($tenantA)->active()->create(['host' => 'media-endpoint-a.beta-bos.test']);
        Store::factory()->for($tenantA)->create();

        $tenantB = Tenant::factory()->create(['slug' => 'media-endpoint-b']);
        Domain::factory()->for($tenantB)->active()->create(['host' => 'media-endpoint-b.beta-bos.test']);
        Store::factory()->for($tenantB)->create();

        app(TenantContext::class)->set($tenantA);

        $endpoint = TenantStorageEndpoint::create([
            'endpoint_url' => 'https://media-endpoint-a.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => 'tenant-secret',
            'status' => 'active',
        ]);

        $this->assertSame('tenant-secret', $endpoint->fresh()->secret);
        $this->assertStringNotContainsString('tenant-secret', $endpoint->getRawOriginal('secret'));

        app(TenantContext::class)->set($tenantB);

        $this->assertNull(TenantStorageEndpoint::query()->find($endpoint->id));
    }
}
