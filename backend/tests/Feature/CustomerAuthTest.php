<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    /**
     * Register a new customer on the given tenant host through the public API.
     *
     * @return array{0: Tenant, 1: TestResponse, 2: string}
     */
    private function registerCustomer(array $payload = [], ?int $tenantId = null): array
    {
        $tenant = $tenantId !== null
            ? Tenant::findOrFail($tenantId)
            : $this->setUpTenantMember()[0];

        if (! isset($this->tenantHosts[$tenant->id])) {
            $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
            $host = $tenant->slug.'.'.$baseDomain;
            $this->tenantHosts[$tenant->id] = $host;
        }

        $response = $this->tenantRequest('post', '/api/v1/storefront/auth/register', array_merge([
            'first_name' => 'Sara',
            'last_name' => 'Ahmadi',
            'email' => 'sara.ahmadi@example.test',
            'password' => 'customer-pass-123',
        ], $payload), null, $this->tenantHosts[$tenant->id]);

        return [$tenant, $response, $this->tenantHosts[$tenant->id]];
    }

    private function customerMembership(User $user, int $tenantId): TenantMembership
    {
        return TenantMembership::create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);
    }

    #[Test]
    public function customer_can_register_on_tenant_host(): void
    {
        [$tenant, $response, $host] = $this->registerCustomer();

        $response->assertCreated()
            ->assertJsonPath('user.email', 'sara.ahmadi@example.test')
            ->assertJsonPath('user.name', 'Sara Ahmadi')
            ->assertJsonMissing(['password', 'token', 'api_key']);

        $user = User::query()->where('email', 'sara.ahmadi@example.test')->firstOrFail();

        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        // Customer identity is tenant-scoped and deterministic.
        $this->assertDatabaseHas('user_identities', [
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'type' => 'customer',
            'status' => 'active',
        ]);

        // The registered customer is logged in for the current session.
        $this->assertAuthenticated();
    }

    #[Test]
    public function customer_registration_is_idempotent_for_same_email(): void
    {
        [$tenant, $first] = $this->registerCustomer();

        $first->assertCreated();
        $userId = $first->json('user.id');

        $second = $this->tenantRequest('post', '/api/v1/storefront/auth/register', [
            'first_name' => 'Sara',
            'last_name' => 'Ahmadi',
            'email' => 'sara.ahmadi@example.test',
            'password' => 'customer-pass-123',
        ], null, $this->tenantHosts[$tenant->id]);

        $second->assertOk()
            ->assertJsonPath('user.id', $userId);

        // One user with that email, one customer membership (the setup owner
        // membership and setup user are separate records).
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', ['email' => 'sara.ahmadi@example.test']);
        $this->assertDatabaseCount('tenant_memberships', 2);
        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $userId,
            'role' => MembershipRole::Customer->value,
        ]);
    }

    #[Test]
    public function customer_registration_requires_tenant_context(): void
    {
        $response = $this->postJson('/api/v1/storefront/auth/register', [
            'first_name' => 'Sara',
            'last_name' => 'Ahmadi',
            'email' => 'sara.ahmadi@example.test',
            'password' => 'customer-pass-123',
        ]);

        $response->assertNotFound();
        $this->assertDatabaseCount('users', 0);
    }

    #[Test]
    public function customer_registration_never_accepts_tenant_id_from_client(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        [$tenantB] = $this->setUpTenantMember();

        // Attempt to register on tenant A while claiming tenant B in the body.
        [$tenant, $response] = $this->registerCustomer(['tenant_id' => $tenantB->id], $tenantA->id);

        $response->assertCreated();

        $user = User::query()->where('email', 'sara.ahmadi@example.test')->firstOrFail();

        // Membership is scoped to the HOST tenant (A), never the claimed tenant (B).
        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $tenantA->id,
            'user_id' => $user->id,
            'role' => MembershipRole::Customer->value,
        ]);
        $this->assertDatabaseMissing('tenant_memberships', [
            'tenant_id' => $tenantB->id,
            'user_id' => $user->id,
        ]);
    }

    #[Test]
    public function customer_registration_rejects_platform_admin_email(): void
    {
        $platformAdmin = User::factory()->create([
            'email' => 'sara.ahmadi@example.test',
            'is_platform_admin' => true,
        ]);

        [$tenant] = $this->setUpTenantMember();
        [$registeredTenant, $response] = $this->registerCustomer([], $tenant->id);

        $response->assertForbidden();

        $this->assertDatabaseMissing('tenant_memberships', [
            'tenant_id' => $registeredTenant->id,
            'user_id' => $platformAdmin->id,
        ]);
    }

    #[Test]
    public function customer_login_happy_path(): void
    {
        [$tenant, $register] = $this->registerCustomer();

        $register->assertCreated();

        $login = $this->tenantRequest('post', '/api/v1/storefront/auth/login', [
            'email' => 'sara.ahmadi@example.test',
            'password' => 'customer-pass-123',
        ], null, $this->tenantHosts[$tenant->id]);

        $login->assertOk()
            ->assertJsonPath('user.email', 'sara.ahmadi@example.test')
            ->assertJsonMissing(['password', 'token', 'api_key']);
    }

    #[Test]
    public function customer_login_rejects_invalid_credentials(): void
    {
        [$tenant] = $this->registerCustomer();

        $response = $this->tenantRequest('post', '/api/v1/storefront/auth/login', [
            'email' => 'sara.ahmadi@example.test',
            'password' => 'wrong-password',
        ], null, $this->tenantHosts[$tenant->id]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function customer_login_is_scoped_to_the_resolved_tenant(): void
    {
        [$tenantA] = $this->registerCustomer();
        [$tenantB] = $this->setUpTenantMember();

        // Same credentials on tenant B's host must not authenticate.
        $response = $this->tenantRequest('post', '/api/v1/storefront/auth/login', [
            'email' => 'sara.ahmadi@example.test',
            'password' => 'customer-pass-123',
        ], null, $this->tenantHosts[$tenantB->id]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    #[Test]
    public function customer_cannot_access_store_admin_routes(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $customer = User::factory()->create(['password' => 'customer-pass-123']);
        $this->customerMembership($customer, $tenant->id);

        // A customer (even with an active membership) must not reach store-admin endpoints.
        $this->actingAs($customer)
            ->tenantRequest('get', '/api/v1/store/products', [], null, $this->tenantHosts[$tenant->id])
            ->assertForbidden();
    }

    #[Test]
    public function customer_cannot_access_platform_admin_routes(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $customer = User::factory()->create();
        $this->customerMembership($customer, $tenant->id);

        $token = $customer->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->get('/api/v1/platform/tenants');

        $response->assertForbidden();
    }

    #[Test]
    public function cart_requires_customer_authentication(): void
    {
        [$tenant, $variant] = $this->createVariant();

        $response = $this->tenantRequest('post', '/api/v1/cart/items', [
            'variant_id' => $variant->id,
            'quantity' => 1,
        ], null, $this->tenantHosts[$tenant->id]);

        $response->assertUnauthorized();

        $this->assertDatabaseCount('carts', 0);
    }

    private function createVariant(): array
    {
        [$tenant] = $this->setUpTenantMember();

        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create(['status' => 'active']);
        $variant = ProductVariant::factory()->for($product)->create([
            'price' => 1_000_000,
            'stock_quantity' => 10,
            'status' => 'active',
        ]);

        return [$tenant, $variant];
    }
}
