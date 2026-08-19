<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class RequestIdAndErrorHandlingTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_server_generates_request_id_when_missing(): void
    {
        $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Request-Id');
    }

    public function test_client_request_id_is_preserved(): void
    {
        $this->setUpTenantMember();

        $clientId = 'test-request-id-123';
        $this->withHeader('X-Request-Id', $clientId)
            ->tenantRequest('get', '/api/v1/health', token: null)
            ->assertOk()
            ->assertHeader('X-Request-Id', $clientId);
    }

    public function test_unbounded_client_request_id_is_replaced(): void
    {
        $response = $this->withHeader('X-Request-Id', str_repeat('a', 101))
            ->getJson('/api/v1/health')
            ->assertOk()
            ->assertHeader('X-Request-Id');

        $this->assertNotSame(str_repeat('a', 101), $response->headers->get('X-Request-Id'));
    }

    public function test_api_exception_returns_json_with_request_id(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/store/categories/999999', token: $token);

        $response->assertNotFound()
            ->assertHeader('Content-Type', 'application/json')
            ->assertHeader('X-Request-Id')
            ->assertJsonStructure(['message', 'request_id']);
    }

    public function test_production_response_does_not_expose_trace_or_paths(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/store/categories/999999', token: $token);

        $response->assertNotFound()
            ->assertHeader('X-Request-Id')
            ->assertJsonMissing(['trace', 'file', 'line', 'query', 'exception']);
    }

    public function test_html_exception_renders_the_generic_error_page(): void
    {
        $this->get('/missing-page')
            ->assertNotFound()
            ->assertSee('صفحه مورد نظر یافت نشد')
            ->assertDontSee('missing-page');
    }
}
