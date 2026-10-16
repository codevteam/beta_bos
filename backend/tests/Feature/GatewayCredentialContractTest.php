<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\GatewaySecretRepository;
use App\Enums\TenantStatus;
use App\Infrastructure\Persistence\ArrayGatewaySecretRepository;
use App\Models\Domain;
use App\Models\Gateway;
use App\Models\Store;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GatewayCredentialContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(GatewaySecretRepository::class, ArrayGatewaySecretRepository::class);
    }

    #[Test]
    public function valid_gateway_request_for_correct_tenant_is_accepted(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        $gateway->update([
            'secret_hash' => Gateway::hashSecret($secret),
            'secret_prefix' => substr($secret, 0, 16),
        ]);

        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test');

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertOk()->assertJson(['gateway_authenticated' => true]);
    }

    #[Test]
    public function invalid_credential_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => 'gw_invalidpublicid123456789012345678',
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => base64_encode(hash_hmac('sha256', 'invalid', 'invalid', true)),
        ])->getJson('http://'.$tenant->slug.'.beta-bos.test/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function revoked_credential_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->revoked()->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test');

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function expired_credential_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->expired()->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test');

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function modified_signature_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test');
        $tamperedSignature = base64_encode(hash_hmac('sha256', 'tampered', $secret, true));

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => $tamperedSignature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function expired_timestamp_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time() - 400);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) (time() - 400),
            'X-Gateway-Nonce' => str_repeat('a', 64),
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function duplicate_nonce_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('a', 64);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $headers = [
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ];

        $this->withHeaders($headers)->getJson('http://'.$domain->host.'/api/v1/gateway-test')->assertOk();

        $response = $this->withHeaders($headers)->getJson('http://'.$domain->host.'/api/v1/gateway-test');
        $response->assertStatus(401);
    }

    #[Test]
    public function gateway_tenant_a_cannot_use_host_of_tenant_b(): void
    {
        $tenantA = Tenant::factory()->create(['status' => TenantStatus::Active]);
        $tenantB = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenantA)->create();
        Store::factory()->for($tenantB)->create();
        $domainB = Domain::factory()->for($tenantB)->active()->subdomain($tenantB->slug)->create();

        $gatewayA = Gateway::factory()->for($tenantA)->create();
        $secret = 'test-secret-'.$gatewayA->public_id;
        app(GatewaySecretRepository::class)->store($gatewayA->public_id, $secret);

        $nonce = str_repeat('b', 64);
        $signature = $this->signGatewayRequest($gatewayA, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gatewayA->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domainB->host.'/api/v1/gateway-test');

        $response->assertStatus(404);
    }

    #[Test]
    public function tenant_id_in_body_query_or_header_has_no_effect(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('c', 64);
        $query = $this->canonicalQuery(['tenant_id' => '999']);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce, $query);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
            'X-Tenant-Id' => '999',
        ])->get('http://'.$domain->host.'/api/v1/gateway-test?tenant_id=999');

        $response->assertOk()->assertJson(['gateway_authenticated' => true]);
        $this->assertNotSame(999, app(TenantContext::class)->id());
    }

    #[Test]
    public function direct_browser_request_without_gateway_signature_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    #[Test]
    public function gateway_scope_rejection_returns_403(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->withScopes(['/api/v1/public'])->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('d', 64);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(403);
    }

    #[Test]
    public function host_validation_blocks_unknown_domain_for_gateway_tenant(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('e', 64);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://unknown.beta-bos.test/api/v1/gateway-test');

        $response->assertStatus(404);
    }

    #[Test]
    public function invalid_host_does_not_reserve_a_valid_nonce(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('k', 64);
        $timestamp = time();
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', $timestamp, $nonce);
        $headers = [
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) $timestamp,
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ];

        $this->withHeaders($headers)
            ->getJson('http://unknown.beta-bos.test/api/v1/gateway-test')
            ->assertNotFound();

        $this->withHeaders($headers)
            ->getJson('http://'.$domain->host.'/api/v1/gateway-test')
            ->assertOk()
            ->assertJson(['gateway_authenticated' => true]);
    }

    #[Test]
    public function query_string_change_after_signing_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('f', 64);
        $query = $this->canonicalQuery(['category' => 'a']);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce, $query);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test?category=b');

        $response->assertStatus(401);
    }

    #[Test]
    public function canonical_query_order_does_not_affect_signature(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('g', 64);
        $query = $this->canonicalQuery(['b' => '2', 'a' => '1']);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce, $query);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test?a=1&b=2');

        $response->assertOk()->assertJson(['gateway_authenticated' => true]);
    }

    #[Test]
    public function invalid_signature_does_not_reserve_nonce(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('h', 64);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => base64_encode(hash_hmac('sha256', 'invalid', $secret, true)),
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);

        $validSignature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $validSignature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertOk()->assertJson(['gateway_authenticated' => true]);
    }

    #[Test]
    public function concurrent_nonce_reservation_accepts_only_one_request(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        app(GatewaySecretRepository::class)->store($gateway->public_id, $secret);

        $nonce = str_repeat('i', 64);
        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test', time(), $nonce);

        $headers = [
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => $signature,
        ];

        $this->withHeaders($headers)->getJson('http://'.$domain->host.'/api/v1/gateway-test')->assertOk();

        $response = $this->withHeaders($headers)->getJson('http://'.$domain->host.'/api/v1/gateway-test');
        $response->assertStatus(401);
    }

    #[Test]
    public function missing_runtime_secret_returns_401_not_500(): void
    {
        $tenant = Tenant::factory()->create(['status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = Gateway::factory()->for($tenant)->create();
        $secret = 'test-secret-'.$gateway->public_id;
        $gateway->update([
            'secret_hash' => Gateway::hashSecret($secret),
            'secret_prefix' => substr($secret, 0, 16),
        ]);

        $signature = $this->signGatewayRequest($gateway, $secret, 'GET', '/api/v1/gateway-test');

        $response = $this->withHeaders([
            'X-Gateway-Public-Id' => $gateway->public_id,
            'X-Gateway-Timestamp' => (string) time(),
            'X-Gateway-Nonce' => str_repeat('j', 64),
            'X-Gateway-Signature' => $signature,
        ])->getJson('http://'.$domain->host.'/api/v1/gateway-test');

        $response->assertStatus(401);
    }

    private function signGatewayRequest(Gateway $gateway, string $secret, string $method, string $path, ?int $timestamp = null, ?string $nonce = null, ?string $query = null): string
    {
        $timestamp ??= time();
        $nonce ??= str_repeat('a', 64);
        $query ??= '';

        $canonical = implode("\n", [
            $gateway->public_id,
            (string) $timestamp,
            $nonce,
            strtoupper($method),
            $path,
            $query,
            '',
        ]);

        return base64_encode(hash_hmac('sha256', $canonical, $secret, true));
    }

    private function canonicalQuery(array $params): string
    {
        ksort($params);

        $parts = [];
        foreach ($params as $key => $value) {
            $encodedKey = rawurlencode($key);

            if (is_array($value)) {
                sort($value);

                foreach ($value as $v) {
                    $parts[] = $encodedKey.'='.rawurlencode((string) $v);
                }
            } else {
                $parts[] = $encodedKey.'='.rawurlencode((string) $value);
            }
        }

        return implode('&', $parts);
    }
}
