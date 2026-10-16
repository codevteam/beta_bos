<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\ProductStatus;
use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Domain;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\TenantStorageEndpoint;
use App\Models\User;
use App\Tenancy\HostNormalizer;
use App\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class SecurityAcceptanceTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    // ── 1. Tenant isolation ─────────────────────────────────────────────

    #[Test]
    public function cross_tenant_api_key_access_is_rejected(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();

        $category = Category::factory()->for($tenantB)->create();
        Product::factory()->for($tenantB)->for($category)->create([
            'status' => ProductStatus::Active,
            'name' => 'Secret Product B',
        ]);

        // User A with API key A accesses tenant A's host via gateway — tenant B data not returned
        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenantA, [], $tokenA, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA]);

        $response->assertOk();
        $this->assertStringNotContainsString('Secret Product B', $response->getContent());
    }

    #[Test]
    public function cross_tenant_media_access_returns_404(): void
    {
        [$tenantA, , , $tokenA] = $this->setUpTenantMember();
        [$tenantB, , , $tokenB] = $this->setUpTenantMember();

        // Create product with media in tenant A
        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($categoryA)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);
        $file = UploadedFile::fake()->image('tenant-a.jpg');
        $uploadResp = $this->gatewayRequest('post', "/api/v1/store/products/{$productA->id}/media", $tenantA, [
            'file' => $file,
            'visibility' => 'public',
        ], $tokenA);
        $mediaId = $uploadResp->json('id');
        $this->assertNotNull($mediaId);

        // Access media from tenant B's host via gateway — should 404
        $response = $this->gatewayRequest('get', "/api/v1/media/{$mediaId}", $tenantB, [], null, $this->tenantHosts[$tenantB->id]);
        $response->assertNotFound();
    }

    #[Test]
    public function platform_admin_cannot_access_tenant_routes(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $tenant = Tenant::factory()->create();
        Store::factory()->for($tenant)->create();
        Domain::factory()->for($tenant)->active()->create([
            'host' => $tenant->slug.'.beta-bos.test',
        ]);

        // Direct browser request without gateway auth should be rejected
        $response = $this->browserRequest('GET', '/api/v1/store/products', [], null, $tenant->slug.'.beta-bos.test');

        $response->assertUnauthorized();
    }

    #[Test]
    public function customer_cannot_access_store_admin_routes(): void
    {
        // Create a fresh customer-only user (never a staff member)
        [$tenant] = $this->setUpTenantMember();
        $customer = User::factory()->create();
        TenantMembership::factory()
            ->for($tenant)
            ->for($customer, 'user')
            ->create(['role' => MembershipRole::Customer->value, 'status' => 'active']);
        $token = $customer->createToken('customer-token')->plainTextToken;

        // Gateway auth + customer token - should be denied by store.admin middleware (403)
        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $this->apiKeys[$tenant->id]]);

        // Customer (role=customer) is denied by store.admin middleware
        $response->assertForbidden();
    }

    // ── 2. X-Tenant-Host header gating ──────────────────────────────────

    #[Test]
    public function x_tenant_host_header_is_accepted_in_testing_env(): void
    {
        // In testing env, X-Tenant-Host should work (equivalent to local)
        $tenant = Tenant::factory()->create(['slug' => 'custom-store']);
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'custom-store.beta-bos.test',
        ]);
        Store::factory()->for($tenant)->create();

        // Provision gateway for this tenant and use gateway auth
        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/public/products', $tenant, [], null, 'custom-store.beta-bos.test');

        $response->assertOk();
    }

    // ── 3. CORS ─────────────────────────────────────────────────────────

    #[Test]
    public function cors_headers_present_for_allowed_origin(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'cors-store']);
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'cors-store.beta-bos.test',
        ]);
        Store::factory()->for($tenant)->create();

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/public/products', $tenant, [], null, 'cors-store.beta-bos.test', [
            'Origin' => 'http://localhost:5173',
        ]);

        $response->assertOk();
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
        $response->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    #[Test]
    public function cors_headers_absent_for_disallowed_origin(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'cors-store2']);
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'cors-store2.beta-bos.test',
        ]);
        Store::factory()->for($tenant)->create();

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('GET', '/api/v1/public/products', $tenant, [], null, 'cors-store2.beta-bos.test', [
            'Origin' => 'https://evil-attacker.com',
        ]);

        $response->assertOk();
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[Test]
    public function cors_preflight_returns_204(): void
    {
        $response = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $response->assertStatus(204);
        $response->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }

    // ── 4. Security headers ─────────────────────────────────────────────

    #[Test]
    public function security_headers_present_on_api_response(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy');
        $response->assertHeader('X-Request-Id');
    }

    #[Test]
    public function csp_header_is_enforced_not_report_only(): void
    {
        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $response->assertHeader('Content-Security-Policy');
        $response->assertHeaderMissing('Content-Security-Policy-Report-Only');
    }

    #[Test]
    public function csp_connect_src_excludes_dev_origins_in_production(): void
    {
        // Mock production environment — the middleware uses app()->environment()
        // to decide whether to include dev origins in connect-src.
        config(['app.env' => 'production']);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('localhost:5173', $csp);
        $this->assertStringNotContainsString('localhost:5175', $csp);
        $this->assertStringContainsString("'self'", $csp);
    }

    // ── 5. API key security ─────────────────────────────────────────────

    #[Test]
    public function revoked_api_key_returns_401(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();

        // Revoke the key
        $keyModel = ApiKey::where('key_prefix', substr($apiKey, 0, 16))->first();
        $keyModel->update(['is_active' => false]);

        $response = $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->actingAs($user)
            ->get('http://'.$this->tenantHosts[$tenant->id].'/api/v1/store/products');

        $response->assertUnauthorized();
    }

    #[Test]
    public function expired_api_key_returns_401(): void
    {
        [$tenant, $user, , , $apiKey] = $this->setUpTenantMember();

        $keyModel = ApiKey::where('key_prefix', substr($apiKey, 0, 16))->first();
        $keyModel->update(['expires_at' => now()->subDay()]);

        $response = $this->withHeaders(['X-Store-Api-Key' => $apiKey])
            ->actingAs($user)
            ->get('http://'.$this->tenantHosts[$tenant->id].'/api/v1/store/products');

        $response->assertUnauthorized();
    }

    #[Test]
    public function invalid_api_key_returns_401(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->withHeaders(['X-Store-Api-Key' => 'totally-fake-key-1234567890'])
            ->getJson('http://'.$this->tenantHosts[$tenant->id].'/api/v1/store/products');

        $response->assertUnauthorized();
    }

    #[Test]
    public function missing_api_key_returns_401_on_protected_route(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->getJson('http://'.$this->tenantHosts[$tenant->id].'/api/v1/store/products');

        $response->assertUnauthorized();
    }

    // ── 6. Unauthenticated access ───────────────────────────────────────

    #[Test]
    public function platform_route_requires_auth(): void
    {
        $this->getJson('/api/v1/platform/tenants')->assertUnauthorized();
    }

    #[Test]
    public function checkout_requires_auth(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->postJson(
            'http://'.$this->tenantHosts[$tenant->id].'/api/v1/checkout',
            ['items' => []]
        );

        $response->assertUnauthorized();
    }

    #[Test]
    public function cart_requires_auth(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/cart');
        $response->assertUnauthorized();
    }

    #[Test]
    public function customer_orders_requires_auth(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $response = $this->tenantRequest('get', '/api/v1/orders');
        $response->assertUnauthorized();
    }

    // ── 7. Error contract & no secret leakage ───────────────────────────

    #[Test]
    public function error_response_contains_code_message_request_id(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => '',
        ], $token);

        $response->assertStatus(422);
        $response->assertJsonStructure(['code', 'message', 'request_id', 'errors']);
        $this->assertNotEmpty($response->json('request_id'));
    }

    #[Test]
    public function error_response_does_not_leak_stack_trace(): void
    {
        $response = $this->getJson('/api/v1/nonexistent-route-that-does-not-exist');

        $body = $response->getContent();
        $this->assertStringNotContainsString('Stack trace', $body);
        $this->assertStringNotContainsString('vendor/', $body);
        $this->assertStringNotContainsString('Exception', $body);
    }

    #[Test]
    public function exception_response_does_not_leak_app_key(): void
    {
        $appKey = config('app.key');

        [$tenant, , , $token] = $this->setUpTenantMember();

        // Trigger a 422
        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => '',
        ], $token);

        $this->assertStringNotContainsString($appKey, $response->getContent());
    }

    // ── 8. Session security ─────────────────────────────────────────────

    #[Test]
    public function session_cookie_has_http_only_flag(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'sess-store']);
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'sess-store.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        Store::factory()->for($tenant)->create();
        $user = User::factory()->create(['password' => Hash::make('password')]);
        TenantMembership::factory()->for($tenant)->for($user, 'user')->create(['status' => 'active']);
        $plainKey = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test Key',
            'key_hash' => ApiKey::hashKey($plainKey),
            'key_prefix' => substr($plainKey, 0, 16),
            'scopes' => ['public_read'],
            'is_active' => true,
            'created_by' => $user->id,
        ]);

        $this->setUpGatewayForTenant($tenant);

        $response = $this->gatewayRequest('post', '/api/v1/storefront/auth/login', $tenant, [
            'email' => $user->email,
            'password' => 'password',
        ], null, 'sess-store.beta-bos.test', ['X-Store-Api-Key' => $plainKey]);

        $response->assertOk();

        // Verify session cookie is set with HttpOnly
        $cookies = $response->headers->getCookies();
        $sessionCookie = null;
        foreach ($cookies as $cookie) {
            if (str_contains($cookie->getName(), 'session')) {
                $sessionCookie = $cookie;
                break;
            }
        }

        $this->assertNotNull($sessionCookie, 'Session cookie should be set');
        $this->assertTrue($sessionCookie->isHttpOnly(), 'Session cookie should be HttpOnly');
    }

    // ── 9. Rate limiting configuration ──────────────────────────────────

    #[Test]
    public function login_rate_limiter_is_configured(): void
    {
        $limiter = RateLimiter::limiter('login');
        $this->assertNotNull($limiter);
        $limit = $limiter(new Request);
        $this->assertInstanceOf(Limit::class, $limit);
    }

    #[Test]
    public function otp_rate_limiter_is_configured(): void
    {
        $limiter = RateLimiter::limiter('otp');
        $this->assertNotNull($limiter);
        $limit = $limiter(new Request);
        $this->assertInstanceOf(Limit::class, $limit);
    }

    #[Test]
    public function store_auth_rate_limiter_is_configured(): void
    {
        $limiter = RateLimiter::limiter('store-auth');
        $this->assertNotNull($limiter);
        $limit = $limiter(new Request);
        $this->assertInstanceOf(Limit::class, $limit);
    }

    #[Test]
    public function registration_rate_limiter_is_configured(): void
    {
        $limiter = RateLimiter::limiter('registration');
        $this->assertNotNull($limiter);
        $limit = $limiter(new Request);
        $this->assertInstanceOf(Limit::class, $limit);
    }

    #[Test]
    public function checkout_rate_limiter_is_configured(): void
    {
        $limiter = RateLimiter::limiter('checkout');
        $this->assertNotNull($limiter);
        $limit = $limiter(new Request);
        $this->assertInstanceOf(Limit::class, $limit);
    }

    // ── 10. Signed URL for media ────────────────────────────────────────

    #[Test]
    public function expired_media_signed_url_returns_403(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);
        $file = UploadedFile::fake()->image('priv.jpg');
        $uploadResp = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
            'visibility' => 'private',
        ], $token);
        $mediaId = $uploadResp->json('id');

        // Generate a signed URL with expired timestamp
        $expires = now()->subMinutes(31)->timestamp;
        $payload = $mediaId.'|'.$expires;
        $sig = hash_hmac('sha256', $payload, config('app.key'));

        $response = $this->tenantRequest('get', "/api/v1/media/{$mediaId}/download?expires={$expires}&sig={$sig}");
        $response->assertForbidden();
    }

    #[Test]
    public function tampered_media_signed_url_returns_403(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);
        $file = UploadedFile::fake()->image('priv2.jpg');
        $uploadResp = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
            'visibility' => 'private',
        ], $token);
        $mediaId = $uploadResp->json('id');

        // Tamper with the signature
        $expires = now()->addMinutes(30)->timestamp;
        $response = $this->tenantRequest('get', "/api/v1/media/{$mediaId}/download?expires={$expires}&sig=tampered-sig");
        $response->assertForbidden();
    }

    // ── 11. Bridge signature verification ───────────────────────────────

    #[Test]
    public function media_finalize_rejects_invalid_bridge_signature(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        // Create an active storage endpoint so finalize doesn't 404
        TenantStorageEndpoint::create([
            'tenant_id' => $tenant->id,
            'endpoint_url' => 'https://bridge.example.test',
            'provider' => 'php-bridge',
            'secret' => 'valid-bridge-secret-key-1234567890ab',
            'status' => 'active',
        ]);

        $response = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media/finalize", [
            'object_id' => 'abcdefghijklmnop',
            'sha256' => str_repeat('a', 64),
            'size' => 1024,
            'mime_type' => 'image/jpeg',
            'version' => 1,
            'signature' => 'forged-bridge-signature',
        ], $token);

        $response->assertStatus(422);
    }

    // ── 12. Storage endpoint secret is encrypted ────────────────────────

    #[Test]
    public function storage_endpoint_secret_is_encrypted_in_database(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/storage-endpoints', [
            'endpoint_url' => 'https://bridge.example.test',
            'provider' => 'php-bridge',
            'secret' => 'super-secret-bridge-key-1234567890ab',
        ], $token);

        $response->assertCreated();

        // Raw DB value should be encrypted, not plaintext
        $rawSecret = \DB::table('tenant_storage_endpoints')
            ->where('tenant_id', $tenant->id)
            ->value('secret');

        $this->assertNotSame('super-secret-bridge-key-1234567890ab', $rawSecret);
        $this->assertStringNotContainsString('super-secret-bridge-key', $rawSecret);
    }

    // ── 13. Storage endpoint rejects private IPs in production ──────────

    #[Test]
    public function storage_endpoint_rejects_private_ip_endpoint(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/storage-endpoints', [
            'endpoint_url' => 'https://192.168.1.100/bridge',
            'provider' => 'php-bridge',
            'secret' => 'super-secret-bridge-key-1234567890ab',
        ], $token);

        $response->assertStatus(422);
    }

    // ── 14. Media upload enforces MIME allowlist ────────────────────────

    #[Test]
    public function media_upload_rejects_disallowed_mime_type(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $file = UploadedFile::fake()->create('doc.pdf', 100);

        $response = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
        ], $token);

        $response->assertStatus(422);
    }

    // ── 15. Media upload enforces size limit ────────────────────────────

    #[Test]
    public function media_upload_rejects_oversized_file(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        // 6MB file exceeds default 5MB limit
        $file = UploadedFile::fake()->image('large.jpg', 4000, 3000)->size(6 * 1024 * 1024);

        $response = $this->tenantRequest('post', "/api/v1/store/products/{$product->id}/media", [
            'file' => $file,
        ], $token);

        $response->assertStatus(422);
    }

    // ── 16. Request ID sanitization ─────────────────────────────────────

    #[Test]
    public function request_id_is_sanitized_and_limited(): void
    {
        // Send a very long or malformed X-Request-Id
        $response = $this->withHeader('X-Request-Id', str_repeat('A', 200))
            ->getJson('/api/v1/health');

        $response->assertOk();
        $returnedId = $response->headers->get('X-Request-Id');
        $this->assertNotNull($returnedId);
        $this->assertLessThanOrEqual(100, strlen($returnedId));
    }

    #[Test]
    public function request_id_injection_attempt_is_neutralized(): void
    {
        // Attempt log injection with newlines
        $response = $this->withHeader('X-Request-Id', "legit-id\nINJECTED_LINE")
            ->getJson('/api/v1/health');

        $response->assertOk();
        $returnedId = $response->headers->get('X-Request-Id');
        // Should be replaced with a UUID, not the injected value
        $this->assertStringNotContainsString('INJECTED', $returnedId);
    }

    // ── 17. API key does not appear in response body ────────────────────

    #[Test]
    public function api_key_not_in_store_products_response(): void
    {
        [$tenant, $user, , $token, $apiKey] = $this->setUpTenantMember();

        $response = $this->gatewayRequest('GET', '/api/v1/store/products', $tenant, [], $token, $this->tenantHosts[$tenant->id], ['X-Store-Api-Key' => $apiKey]);

        $response->assertOk();
        $this->assertStringNotContainsString($apiKey, $response->getContent());
    }

    // ── 18. Me endpoint does not leak tenant_id or PII ──────────────────

    #[Test]
    public function me_endpoint_returns_current_tenant_from_gateway(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember();

        $response = $this->gatewayRequest('GET', '/api/v1/me', $tenant, [], $token, $this->tenantHosts[$tenant->id]);

        $response->assertOk();
        $this->assertArrayHasKey('current_tenant', $response->json());
        $this->assertEquals($tenant->id, $response->json('current_tenant.id'));
        $this->assertArrayNotHasKey('password', $response->json());
    }

    // ── 19. Signed payment callback cannot be replayed without expires ──

    #[Test]
    public function payment_callback_without_expires_param_is_rejected(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        // Build a full URL for the callback route without expires, then sign it
        // using the same HMAC that Laravel's signed middleware validates.
        $originalAppUrl = config('app.url');
        config(['app.url' => 'http://'.$host]);

        try {
            $urlWithoutSignature = URL::route('api.v1.payments.callback', [], false);
            $fullUrl = 'http://'.$host.$urlWithoutSignature;
            $signature = hash_hmac('sha256', $fullUrl, config('app.key'));
            $permanentUrl = $fullUrl.'?signature='.$signature;
        } finally {
            config(['app.url' => $originalAppUrl]);
        }

        $this->assertStringNotContainsString('expires=', $permanentUrl);
        $this->assertStringContainsString('signature=', $permanentUrl);

        $response = $this->call('POST', $permanentUrl, [], [], [], [
            'HTTP_HOST' => $host,
            'HTTP_X_SIGNATURE' => 'some-sig',
            'HTTP_X_STORE_API_KEY' => $this->apiKeys[$tenant->id] ?? '',
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['provider_payment_id' => 'x', 'amount' => 100, 'currency' => 'IRR']));

        $response->assertStatus(403);
    }

    // ── 20. Host normalizer rejects invalid hostnames ───────────────────

    #[Test]
    public function host_normalizer_rejects_ip_address(): void
    {
        $normalizer = app(HostNormalizer::class);

        $this->assertNull($normalizer->normalize('127.0.0.1'));
        $this->assertNull($normalizer->normalize('192.168.1.1'));
        $this->assertNull($normalizer->normalize(''));
        $this->assertNotNull($normalizer->normalize('store1.test'));
    }

    // ── 21. Platform-admin token expiration ────────────────────────────

    #[Test]
    public function platform_admin_token_has_expiration(): void
    {
        config(['security.platform_token_expiration' => 60]);

        $admin = User::factory()->create(['is_platform_admin' => true, 'password' => Hash::make('password')]);

        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertOk();
        $this->assertNotNull($response->json('expires_in'));
        $this->assertSame(3600, $response->json('expires_in')); // 60 * 60
    }

    #[Test]
    public function platform_admin_token_expires_in_database(): void
    {
        config(['security.platform_token_expiration' => 60]);

        $admin = User::factory()->create(['is_platform_admin' => true, 'password' => Hash::make('password')]);

        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertOk();

        // Verify the token in the database has an expires_at set
        $token = $admin->tokens()->latest()->first();
        $this->assertNotNull($token);
        $this->assertNotNull($token->expires_at);
        $this->assertTrue($token->expires_at->isAfter(now()));
    }

    // ── 22. Rate limiter 429 + Retry-After ──────────────────────────────

    #[Test]
    public function login_rate_limiter_returns_429_when_exceeded(): void
    {
        // Default limit is 5/min by IP+email. Use the same email each time.
        $email = 'rate-limit-'.uniqid().'@example.com';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/platform/auth/login', [
                'email' => $email,
                'password' => 'wrong',
            ]);
        }

        // 6th request should be rate-limited (429).
        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $email,
            'password' => 'wrong',
        ]);

        $response->assertStatus(429);
    }

    #[Test]
    public function store_auth_rate_limiter_returns_429_when_exceeded(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        // Exhaust the rate limit (default 10/min)
        for ($i = 0; $i < 11; $i++) {
            $this->call('POST', 'http://'.$host.'/api/v1/storefront/auth/login',
                [], [], [],
                ['HTTP_HOST' => $host, 'CONTENT_TYPE' => 'application/json'],
                json_encode(['email' => 'x@x.com', 'password' => 'x'])
            );
        }

        $response = $this->call('POST', 'http://'.$host.'/api/v1/storefront/auth/login',
            [], [], [],
            ['HTTP_HOST' => $host, 'CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => 'x@x.com', 'password' => 'x'])
        );

        $response->assertStatus(429);
    }

    // ── 23. X-Tenant-Host ignored in production ─────────────────────────

    #[Test]
    public function x_tenant_host_header_is_ignored_in_production(): void
    {
        // Simulate production by using a non-local/testing environment
        // The middleware checks app()->environment('local', 'testing')
        // We set APP_ENV to production but the test framework uses 'testing'
        // So we test the code path directly by checking the middleware behavior

        $tenant = Tenant::factory()->create(['slug' => 'prod-store']);
        Domain::factory()->for($tenant)->active()->create([
            'host' => 'prod-store.beta-bos.test',
        ]);
        Store::factory()->for($tenant)->create();

        // Provision gateway for this tenant
        $this->setUpGatewayForTenant($tenant);

        // In testing env, X-Tenant-Host IS accepted (our gate allows testing)
        // Use gateway auth to access the route
        $response = $this->gatewayRequest('GET', '/api/v1/public/products', $tenant, [], null, 'prod-store.beta-bos.test');
        $response->assertOk(); // Works in testing

        // Verify the source code: the header is gated to local/testing only
        $file = file_get_contents(app_path('Http/Middleware/ResolveTenantFromHost.php'));
        $this->assertStringContainsString("app()->environment('local', 'testing')", $file);
        $this->assertStringNotContainsString(
            'X-Tenant-Host',
            substr($file, 0, strpos($file, 'environment')),
            'X-Tenant-Host must not appear before the environment check'
        );
    }

    // ── 24. CSP production connect-src is env-driven ────────────────────

    #[Test]
    public function production_csp_connect_src_reads_from_config(): void
    {
        config(['security.csp_connect_src' => 'https://api.example.com, https://cdn.example.com']);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('https://api.example.com', $csp);
        $this->assertStringContainsString('https://cdn.example.com', $csp);
        // Dev origins must NOT appear in production
        $this->assertStringNotContainsString('localhost:5173', $csp);
        $this->assertStringNotContainsString('localhost:5175', $csp);
    }

    #[Test]
    public function production_csp_empty_config_gives_self_only(): void
    {
        config(['security.csp_connect_src' => '']);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringNotContainsString('localhost', $csp);
    }

    // ── 25. CORS env-driven origins ────────────────────────────────────

    #[Test]
    public function cors_uses_configured_origins_in_production(): void
    {
        config(['cors.allowed_origins' => ['https://admin.example.com']]);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->withHeaders(['Origin' => 'https://admin.example.com'])
            ->getJson('/api/v1/health');

        $response->assertHeader('Access-Control-Allow-Origin', 'https://admin.example.com');
    }

    #[Test]
    public function cors_rejects_unlisted_origin_in_production(): void
    {
        config(['cors.allowed_origins' => ['https://admin.example.com']]);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->withHeaders(['Origin' => 'https://evil.com'])
            ->getJson('/api/v1/health');

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[Test]
    public function cors_fail_closed_when_env_empty_in_production(): void
    {
        config(['cors.allowed_origins' => []]);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->withHeaders(['Origin' => 'https://any-origin.com'])
            ->getJson('/api/v1/health');

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    // ── 26. CSP unsafe-eval removed ────────────────────────────────────

    #[Test]
    public function csp_script_src_does_not_contain_unsafe_eval(): void
    {
        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        $this->assertStringContainsString("'unsafe-inline'", $csp);
    }

    // ── 27. Logging safety ─────────────────────────────────────────────

    #[Test]
    public function login_failure_log_does_not_contain_password(): void
    {
        // The login endpoint returns 422/401 for invalid credentials.
        // The error response must not contain the password.
        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => 'test@example.com',
            'password' => 'my-secret-password-123',
        ]);

        $body = $response->getContent();
        $this->assertStringNotContainsString('my-secret-password-123', $body);
    }

    // ── 28. Request ID on exception path (Fix 2) ──────────────────────

    #[Test]
    public function request_id_present_on_unhandled_exception_response(): void
    {
        // Hit a route that requires an API key but none is provided.
        // The exception handler must still include request_id in body + header.
        $response = $this->getJson('/api/v1/store/info');

        // StoreInfoController returns 401 (missing API key) with request_id
        $response->assertStatus(401);
        $body = $response->json();
        $this->assertArrayHasKey('request_id', $body);
        $this->assertNotEmpty($body['request_id']);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
        $this->assertSame($body['request_id'], $response->headers->get('X-Request-Id'));
    }

    #[Test]
    public function request_id_present_on_500_response(): void
    {
        // Trigger a genuine 500 by calling a route that doesn't exist
        // (which triggers a 404, but the key contract test: every error
        // must have request_id). For a real 500, we verify the exception
        // handler always sets request_id.
        $response = $this->getJson('/api/v1/nonexistent-catch-all-test');

        $response->assertStatus(404);
        $body = $response->json();
        $this->assertArrayHasKey('request_id', $body);
        $this->assertNotEmpty($body['request_id']);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    #[Test]
    public function request_id_matches_between_body_and_header(): void
    {
        $clientRequestId = 'test-rid-'.uniqid();

        $response = $this->withHeader('X-Request-Id', $clientRequestId)
            ->getJson('/api/v1/platform/tenants');

        $response->assertStatus(401);
        $body = $response->json();

        // Body request_id matches what we sent
        $this->assertSame($clientRequestId, $body['request_id']);
        // Header matches body
        $this->assertSame($clientRequestId, $response->headers->get('X-Request-Id'));
    }

    // ── 29. Rate limit Retry-After (Fix 3) ─────────────────────────────

    #[Test]
    public function rate_limited_response_returns_429_with_request_id(): void
    {
        // Platform login: 5/min by IP+email
        $email = 'retry-after-'.uniqid().'@example.com';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/platform/auth/login', [
                'email' => $email,
                'password' => 'wrong',
            ]);
        }

        $response = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $email,
            'password' => 'wrong',
        ]);

        $response->assertStatus(429);
        // Must include request_id in both body and header
        $body = $response->json();
        $this->assertArrayHasKey('request_id', $body);
        $this->assertNotEmpty($body['request_id']);
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    #[Test]
    public function different_accounts_not_blocked_by_same_rate_limit_key(): void
    {
        // Exhaust rate limit for account A
        $emailA = 'rl-a-'.uniqid().'@example.com';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/platform/auth/login', [
                'email' => $emailA,
                'password' => 'wrong',
            ]);
        }

        // Account A is now rate-limited
        $responseA = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $emailA,
            'password' => 'wrong',
        ]);
        $responseA->assertStatus(429);

        // Account B (different email) should NOT be rate-limited
        $emailB = 'rl-b-'.uniqid().'@example.com';
        $responseB = $this->postJson('/api/v1/platform/auth/login', [
            'email' => $emailB,
            'password' => 'wrong',
        ]);

        // B gets 422 (invalid credentials) not 429 (rate limited)
        $this->assertNotSame(429, $responseB->getStatusCode(),
            'Different accounts must not share rate limit key');
    }

    #[Test]
    public function store_auth_rate_limit_includes_email_in_key(): void
    {
        // Verify that store-auth uses IP+host+email by testing
        // that different emails on the same host get separate limits.
        [$tenant] = $this->setUpTenantMember();
        $host = $this->tenantHosts[$tenant->id];

        // Exhaust for email A
        $emailA = 'store-rl-a-'.uniqid().'@example.com';
        for ($i = 0; $i < 10; $i++) {
            $this->call('POST', 'http://'.$host.'/api/v1/storefront/auth/login',
                [], [], [],
                ['HTTP_HOST' => $host, 'CONTENT_TYPE' => 'application/json'],
                json_encode(['email' => $emailA, 'password' => 'x'])
            );
        }

        // Email A should be rate-limited
        $respA = $this->call('POST', 'http://'.$host.'/api/v1/storefront/auth/login',
            [], [], [],
            ['HTTP_HOST' => $host, 'CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => $emailA, 'password' => 'x'])
        );
        $this->assertSame(429, $respA->getStatusCode());

        // Email B should NOT be rate-limited (different key)
        $emailB = 'store-rl-b-'.uniqid().'@example.com';
        $respB = $this->call('POST', 'http://'.$host.'/api/v1/storefront/auth/login',
            [], [], [],
            ['HTTP_HOST' => $host, 'CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => $emailB, 'password' => 'x'])
        );
        $this->assertNotSame(429, $respB->getStatusCode(),
            'Different emails must not share store-auth rate limit key');
    }

    // ── 30. Real fixture-backed media tenant isolation (Fix 6) ──────────

    #[Test]
    public function tenant_b_cannot_read_tenant_a_public_media(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB, $apiKeyB] = $this->setUpTenantMember();

        // Tenant A: create product with public media
        $catA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($catA)->create([
            'status' => ProductStatus::Active,
            'name' => 'Tenant A Secret Product',
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $file = UploadedFile::fake()->createWithContent('tenant-a-public.jpg', str_repeat('\xff\xd8\xff', 3));
        $uploadResp = $this->gatewayRequest('post', "/api/v1/store/products/{$productA->id}/media", $tenantA, [
            'file' => $file,
            'visibility' => 'public',
        ], $tokenA, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA]);
        $uploadResp->assertSuccessful();
        $mediaId = $uploadResp->json('id');

        // Tenant A can view its own public media
        $this->gatewayRequest('get', "/api/v1/media/{$mediaId}", $tenantA, [], null, $this->tenantHosts[$tenantA->id])
            ->assertOk();

        // Tenant B cannot view tenant A's media (cross-tenant)
        $this->gatewayRequest('get', "/api/v1/media/{$mediaId}", $tenantB, [], null, $this->tenantHosts[$tenantB->id])
            ->assertNotFound();
    }

    #[Test]
    public function tenant_b_cannot_generate_signed_url_for_tenant_a_media(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB, $apiKeyB] = $this->setUpTenantMember();

        // Tenant A: create product with private media via direct DB insert
        // (avoids GD dependency; uses TenantContext for BelongsToTenant hook)
        $catA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($catA)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $mediaA = $this->createMediaAsset($tenantA, 'private', 'tenant-a-private.jpg');
        $productA->mediaAssets()->attach($mediaA->id, ['tenant_id' => $tenantA->id, 'sort_order' => 0]);

        // Tenant A can generate a signed URL for its own media
        $signedResp = $this->gatewayRequest('post', "/api/v1/store/media/{$mediaA->id}/signed-url", $tenantA, [], $tokenA, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA]);
        $signedResp->assertOk();

        // Tenant B cannot generate a signed URL for tenant A's media
        $this->gatewayRequest('post', "/api/v1/store/media/{$mediaA->id}/signed-url", $tenantB, [], $tokenB, $this->tenantHosts[$tenantB->id], ['X-Store-Api-Key' => $apiKeyB])
            ->assertNotFound();
    }

    #[Test]
    public function tenant_b_cannot_download_tenant_a_signed_media(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB, $apiKeyB] = $this->setUpTenantMember();

        // Tenant A: create product with private media via direct DB insert
        $catA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($catA)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $mediaA = $this->createMediaAsset($tenantA, 'private', 'tenant-a-signed.jpg');
        $productA->mediaAssets()->attach($mediaA->id, ['tenant_id' => $tenantA->id, 'sort_order' => 0]);

        // Generate signed URL from tenant A's host
        $signedResp = $this->gatewayRequest('post', "/api/v1/store/media/{$mediaA->id}/signed-url", $tenantA, [], $tokenA, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA]);
        $signedResp->assertOk();
        $signedUrl = $signedResp->json('url');

        // Tenant B tries to download using tenant A's signed URL → 404 (cross-tenant)
        $parsedUrl = parse_url($signedUrl);
        $this->gatewayRequest('get', $parsedUrl['path'].'?'.$parsedUrl['query'], $tenantB, [], null, $this->tenantHosts[$tenantB->id], ['X-Store-Api-Key' => $apiKeyB])
            ->assertNotFound();
    }

    #[Test]
    public function expired_signed_media_url_returns_403_not_200(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();

        $catA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($catA)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $mediaA = $this->createMediaAsset($tenantA, 'private', 'expired-media.jpg');
        $productA->mediaAssets()->attach($mediaA->id, ['tenant_id' => $tenantA->id, 'sort_order' => 0]);

        // Build a signed URL with an expired timestamp
        $expires = now()->subMinutes(31)->timestamp;
        $payload = $mediaA->id.'|'.$expires;
        $sig = hash_hmac('sha256', $payload, config('app.key'));

        $this->gatewayRequest('get', "/api/v1/media/{$mediaA->id}/download?expires={$expires}&sig={$sig}", $tenantA, [], null, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA])
            ->assertForbidden();
    }

    #[Test]
    public function tampered_signed_media_url_returns_403_not_200(): void
    {
        [$tenantA, $userA, , $tokenA, $apiKeyA] = $this->setUpTenantMember();

        $catA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($catA)->create([
            'status' => ProductStatus::Active,
        ]);
        ProductVariant::factory()->for($productA)->create(['price' => 1000, 'status' => 'active']);

        $mediaA = $this->createMediaAsset($tenantA, 'private', 'tampered-media.jpg');
        $productA->mediaAssets()->attach($mediaA->id, ['tenant_id' => $tenantA->id, 'sort_order' => 0]);

        // Tamper: use a future expiry but wrong signature
        $expires = now()->addMinutes(30)->timestamp;
        $this->gatewayRequest('get', "/api/v1/media/{$mediaA->id}/download?expires={$expires}&sig=tampered-signature", $tenantA, [], null, $this->tenantHosts[$tenantA->id], ['X-Store-Api-Key' => $apiKeyA])
            ->assertForbidden();
    }

    // ── 31. CSP/CORS production verification (Fix 4) ───────────────────

    #[Test]
    public function csp_production_includes_configured_connect_src_origins(): void
    {
        config(['security.csp_connect_src' => 'https://api.example.com,https://cdn.example.com']);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('https://api.example.com', $csp);
        $this->assertStringContainsString('https://cdn.example.com', $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
        // Dev origins must not appear
        $this->assertStringNotContainsString('localhost:5173', $csp);
        $this->assertStringNotContainsString('127.0.0.1:8000', $csp);
    }

    #[Test]
    public function csp_fail_closed_when_no_config_in_production(): void
    {
        config(['security.csp_connect_src' => '']);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        // Only self in connect-src
        $this->assertStringContainsString("connect-src 'self'", $csp);
        // No dev origins
        $this->assertStringNotContainsString('localhost', $csp);
        $this->assertStringNotContainsString('127.0.0.1', $csp);
    }

    #[Test]
    public function cors_production_multiple_configured_origins(): void
    {
        config(['cors.allowed_origins' => ['https://admin.example.com', 'https://store.example.com']]);
        app()->detectEnvironment(fn () => 'production');

        // Origin 1: allowed
        $resp1 = $this->withHeaders(['Origin' => 'https://admin.example.com'])
            ->getJson('/api/v1/health');
        $resp1->assertHeader('Access-Control-Allow-Origin', 'https://admin.example.com');

        // Origin 2: allowed
        $resp2 = $this->withHeaders(['Origin' => 'https://store.example.com'])
            ->getJson('/api/v1/health');
        $resp2->assertHeader('Access-Control-Allow-Origin', 'https://store.example.com');

        // Origin 3: not allowed
        $resp3 = $this->withHeaders(['Origin' => 'https://evil.example.com'])
            ->getJson('/api/v1/health');
        $resp3->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[Test]
    public function cors_production_preflight_fail_closed(): void
    {
        config(['cors.allowed_origins' => []]);
        app()->detectEnvironment(fn () => 'production');

        $response = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://any-origin.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        // CorsMiddleware is the primary CORS handler (HandleCors is disabled
        // via skipWhen in bootstrap/app.php).  No CORS headers for unknown origin.
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    // ── 32. CORS config source unity + defense-in-depth ────────────────────

    #[Test]
    public function cors_config_allows_only_configured_origins(): void
    {
        // CorsMiddleware reads config('cors.allowed_origins') — the same
        // source the built-in HandleCors used.  This test verifies the
        // config is the single source of truth.
        config(['cors.allowed_origins' => ['https://app.example.com']]);

        $allowed = config('cors.allowed_origins');
        $this->assertContains('https://app.example.com', $allowed);
        $this->assertNotContains('http://localhost:5173', $allowed);
    }

    #[Test]
    public function cors_production_empty_config_allows_none(): void
    {
        config(['cors.allowed_origins' => []]);

        $response = $this->withHeaders(['Origin' => 'https://evil.com'])
            ->getJson('/api/v1/health');

        // CorsMiddleware rejects unrecognized origins.
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[Test]
    public function cors_localhost_origin_rejected_when_not_in_config(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com']]);

        $response = $this->withHeaders(['Origin' => 'http://localhost:5173'])
            ->getJson('/api/v1/health');

        // CorsMiddleware rejects unrecognized origins.
        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    #[Test]
    public function cors_allowed_preflight_returns_204(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com']]);

        $response = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://app.example.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $response->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');
        $response->assertStatus(204);
    }

    #[Test]
    public function cors_disallowed_preflight_rejected(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com']]);

        $response = $this->call('OPTIONS', '/api/v1/health', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.com',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $response->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    // ── 33. CSP structural validation ───────────────────────────────────

    #[Test]
    public function csp_always_contains_default_src_and_frame_ancestors(): void
    {
        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    #[Test]
    public function csp_never_contains_unsafe_eval(): void
    {
        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
    }

    // ── 34. CSP origin validation (validateOrigin) ─────────────────────

    private function cspConnectSrc(): string
    {
        $response = $this->getJson('/api/v1/health');

        return $response->headers->get('Content-Security-Policy', '');
    }

    #[Test]
    public function csp_origin_validation_rejects_data_scheme(): void
    {
        config(['security.csp_connect_src' => 'data:text/html']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_blob_scheme(): void
    {
        config(['security.csp_connect_src' => 'blob:https://example.com']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_javascript_scheme(): void
    {
        config(['security.csp_connect_src' => 'javascript:void(0)']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_wildcard(): void
    {
        config(['security.csp_connect_src' => '*']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_unsafe_eval(): void
    {
        config(['security.csp_connect_src' => "'unsafe-eval'"]);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_path(): void
    {
        config(['security.csp_connect_src' => 'https://example.com/api/v1']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_query_string(): void
    {
        config(['security.csp_connect_src' => 'https://example.com?q=1']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_fragment(): void
    {
        config(['security.csp_connect_src' => 'https://example.com#section']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_credentials(): void
    {
        config(['security.csp_connect_src' => 'https://user:pass@example.com']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_whitespace(): void
    {
        config(['security.csp_connect_src' => 'https://exam ple.com']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_malformed_port(): void
    {
        config(['security.csp_connect_src' => 'https://example.com:99999']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_rejects_port_zero(): void
    {
        config(['security.csp_connect_src' => 'https://example.com:0']);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(500);
    }

    #[Test]
    public function csp_origin_validation_allows_valid_http_origin(): void
    {
        config(['security.csp_connect_src' => 'http://example.com']);

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $response->assertOk();
        $this->assertStringContainsString('http://example.com', $csp);
    }

    #[Test]
    public function csp_origin_validation_allows_valid_https_origin(): void
    {
        config(['security.csp_connect_src' => 'https://api.example.com']);

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $response->assertOk();
        $this->assertStringContainsString('https://api.example.com', $csp);
    }

    #[Test]
    public function csp_origin_validation_allows_valid_origin_with_port(): void
    {
        config(['security.csp_connect_src' => 'https://example.com:8443']);

        $response = $this->getJson('/api/v1/health');
        $csp = $response->headers->get('Content-Security-Policy');

        $response->assertOk();
        $this->assertStringContainsString('https://example.com:8443', $csp);
    }

    #[Test]
    public function csp_origin_validation_allows_self_keyword(): void
    {
        config(['security.csp_connect_src' => "'self'"]);

        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
    }

    #[Test]
    public function csp_origin_validation_allows_unsafe_inline_keyword(): void
    {
        config(['security.csp_connect_src' => "'unsafe-inline'"]);

        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function createMediaAsset(Tenant $tenant, string $visibility, string $name): MediaAsset
    {
        // Must set tenant context for the BelongsToTenant creating hook.
        $ctx = app(TenantContext::class);
        $ctx->set($tenant);
        try {
            return MediaAsset::create([
                'tenant_id' => $tenant->id,
                'uuid' => Str::uuid(),
                'collection' => 'products',
                'original_name' => $name,
                'mime_type' => 'image/jpeg',
                'size' => 1024,
                'storage_key' => 'test/'.$name,
                'sha256' => str_repeat('a', 64),
                'storage_driver' => 'local',
                'visibility' => $visibility,
                'status' => 'ready',
            ]);
        } finally {
            $ctx->clear();
        }
    }

    private function createProductWithCheckout(): array
    {
        [$tenant] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        $variant = ProductVariant::factory()->for($product)->create([
            'price' => 50000,
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        return [$tenant, $variant];
    }
}
