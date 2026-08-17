<?php

namespace Tests\Feature;

use App\Contracts\TenantRepository;
use App\Enums\MembershipRole;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ResolveTenantFromHostTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('tenant.resolve')->get('/tenant-resolution-test', function (TenantContext $context): array {
            return ['tenant_id' => $context->id()];
        });
    }

    public function test_it_resolves_an_active_tenant_from_the_request_host(): void
    {
        $tenant = $this->createTenantWithActiveDomain('store.beta-bos.test');

        $this->assertSame($tenant->id, app(TenantRepository::class)->findActiveByHost('store.beta-bos.test')?->id);

        $this->getJson('http://STORE.BETA-BOS.TEST/tenant-resolution-test')
            ->assertOk()
            ->assertJson(['tenant_id' => $tenant->id]);

        $this->assertFalse(app(TenantContext::class)->hasTenant());
    }

    public function test_it_does_not_resolve_unknown_or_inactive_hosts(): void
    {
        $this->getJson('http://missing.beta-bos.test/tenant-resolution-test')
            ->assertNotFound();
    }

    public function test_x_tenant_host_header_overrides_request_host_in_local_env(): void
    {
        $tenant = $this->createTenantWithActiveDomain('custom.beta-bos.test');

        $this->withHeaders(['X-Tenant-Host' => 'custom.beta-bos.test'])
            ->getJson('http://127.0.0.1:8000/tenant-resolution-test')
            ->assertOk()
            ->assertJson(['tenant_id' => $tenant->id]);

        $this->assertFalse(app(TenantContext::class)->hasTenant());
    }

    public function test_it_does_not_fallback_to_user_membership_for_unknown_host(): void
    {
        $tenant = $this->createTenantWithActiveDomain('store.beta-bos.test');
        $user = User::factory()->create();
        TenantMembership::factory()
            ->for($tenant)
            ->for($user)
            ->create(['role' => MembershipRole::TenantOwner->value, 'status' => 'active']);

        $token = $user->createToken('test')->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('http://unknown.beta-bos.test/tenant-resolution-test')
            ->assertNotFound();

        $this->assertFalse(app(TenantContext::class)->hasTenant());
    }

    private function createTenantWithActiveDomain(string $host): Tenant
    {
        $tenant = Tenant::query()->create(['slug' => 'store', 'name' => 'Store']);
        app(TenantContext::class)->set($tenant);
        $tenant->domains()->create([
            'host' => $host,
            'type' => 'subdomain',
            'verification_token' => 'verification-token',
            'status' => 'active',
        ]);
        app(TenantContext::class)->clear();

        return $tenant;
    }
}
