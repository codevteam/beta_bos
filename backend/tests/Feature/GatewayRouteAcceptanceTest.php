<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Contracts\GatewaySecretRepository;
use App\Enums\ProductStatus;
use App\Enums\TenantStatus;
use App\Infrastructure\Persistence\ArrayGatewaySecretRepository;
use App\Models\Category;
use App\Models\Domain;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\GatewayAuthHelper;
use Tests\TestCase;

class GatewayRouteAcceptanceTest extends TestCase
{
    use GatewayAuthHelper, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(GatewaySecretRepository::class, ArrayGatewaySecretRepository::class);
    }

    #[Test]
    public function valid_gateway_request_for_public_catalog_is_accepted(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'catalog-ok', 'status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $category = Category::factory()->for($tenant)->create(['status' => 'active']);
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => ProductStatus::Active]);
        ProductVariant::factory()->for($product)->create(['price' => 1000, 'status' => 'active']);

        $gateway = $this->provisionGatewayForTenant($tenant);
        $secret = 'test-secret-'.$gateway->public_id;
        $headers = $this->gatewayHeaders($gateway, $secret, 'GET', '/api/v1/public/products');

        $response = $this->withHeaders($headers)
            ->getJson('http://'.$domain->host.'/api/v1/public/products');

        $response->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('products.0.name', $product->name);
    }

    #[Test]
    public function direct_browser_request_to_public_catalog_is_rejected(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'catalog-direct']);
        Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->getJson('http://'.$tenant->slug.'.beta-bos.test/api/v1/public/products');

        $response->assertStatus(401);
    }

    #[Test]
    public function gateway_tenant_cannot_use_other_tenant_host(): void
    {
        $tenantA = Tenant::factory()->create(['slug' => 'gw-host-a', 'status' => TenantStatus::Active]);
        $tenantB = Tenant::factory()->create(['slug' => 'gw-host-b', 'status' => TenantStatus::Active]);
        Store::factory()->for($tenantA)->create();
        Store::factory()->for($tenantB)->create();
        $domainB = Domain::factory()->for($tenantB)->active()->subdomain($tenantB->slug)->create();

        $gatewayA = $this->provisionGatewayForTenant($tenantA);
        $secret = 'test-secret-'.$gatewayA->public_id;
        $headers = $this->gatewayHeaders($gatewayA, $secret, 'GET', '/api/v1/public/products');

        $response = $this->withHeaders($headers)
            ->getJson('http://'.$domainB->host.'/api/v1/public/products');

        $response->assertStatus(404);
    }

    #[Test]
    public function tenant_id_header_is_ignored_by_gateway_auth(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'gw-header-ok', 'status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $gateway = $this->provisionGatewayForTenant($tenant);
        $secret = 'test-secret-'.$gateway->public_id;

        $query = 'tenant_id=999';
        $headers = $this->gatewayHeaders($gateway, $secret, 'GET', '/api/v1/public/products', $query);
        $headers['X-Tenant-Id'] = '999';

        $response = $this->withHeaders($headers)
            ->getJson('http://'.$domain->host.'/api/v1/public/products?tenant_id=999');

        $response->assertOk();
    }

    #[Test]
    public function store_admin_route_requires_gateway_auth(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'store-admin-gw', 'status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->withHeaders(['Host' => $domain->host])
            ->getJson('http://'.$domain->host.'/api/v1/store/products');

        $response->assertStatus(401);
    }

    #[Test]
    public function customer_cart_requires_gateway_auth(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'cart-gw', 'status' => TenantStatus::Active]);
        Store::factory()->for($tenant)->create();
        $domain = Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->withHeaders(['Host' => $domain->host])
            ->getJson('http://'.$domain->host.'/api/v1/cart');

        $response->assertStatus(401);
    }

    #[Test]
    public function gateway_error_contract_contains_request_id(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'gw-error-contract']);
        Domain::factory()->for($tenant)->active()->subdomain($tenant->slug)->create();

        $response = $this->getJson('http://'.$tenant->slug.'.beta-bos.test/api/v1/public/products');

        $response->assertStatus(401);
        $response->assertJsonStructure(['message', 'request_id']);
        $this->assertNotEmpty($response->json('request_id'));
    }

    #[Test]
    public function store_register_remains_public_without_gateway(): void
    {
        $host = 'store-register-gw.beta-bos.test';

        $response = $this->withHeaders(['Host' => $host])
            ->postJson('http://'.$host.'/api/v1/store/register', [
                'store_name' => 'GW Register Store',
                'manager_first_name' => 'GW',
                'manager_last_name' => 'Test',
                'email' => 'gw-register-'.uniqid().'@example.test',
                'password' => 'StrongPass1!',
                'password_confirmation' => 'StrongPass1!',
            ]);

        $response->assertOk();
        $this->assertNotEmpty($response->json('api_key'));
    }
}
