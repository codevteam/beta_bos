<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class Phase9ObservabilityTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    #[Test]
    public function api_response_contains_request_id_header(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/public/categories', [], null, $this->tenantHosts[$tenant->id])
            ->assertHeader('X-Request-Id');
    }

    #[Test]
    public function api_response_contains_security_headers(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/public/categories', [], null, $this->tenantHosts[$tenant->id]);

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-XSS-Protection', '1; mode=block')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    #[Test]
    public function health_endpoint_returns_ok_with_service_name(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'service' => config('app.name'),
            ]);
    }
}
