<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Domain;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenancySchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_owned_records_are_related_to_their_tenant(): void
    {
        $owner = User::factory()->create();
        $tenant = Tenant::query()->create(['slug' => 'sample-store', 'name' => 'Sample Store']);
        app(TenantContext::class)->set($tenant);

        $tenant->store()->create(['name' => 'Sample Store']);
        $tenant->domains()->create([
            'host' => 'sample-store.beta-bos.test',
            'type' => 'subdomain',
            'verification_token' => 'test-verification-token',
        ]);
        $tenant->memberships()->create([
            'user_id' => $owner->id,
            'role' => MembershipRole::TenantOwner,
            'status' => 'active',
        ]);

        $tenant->refresh();

        $this->assertSame('Sample Store', $tenant->store->name);
        $this->assertSame('sample-store.beta-bos.test', $tenant->domains->sole()->host);
        $this->assertSame(MembershipRole::TenantOwner, $tenant->memberships->sole()->role);
    }

    public function test_tenant_scope_hides_data_owned_by_another_tenant(): void
    {
        $firstTenant = Tenant::query()->create(['slug' => 'first-store', 'name' => 'First Store']);
        $secondTenant = Tenant::query()->create(['slug' => 'second-store', 'name' => 'Second Store']);
        $context = app(TenantContext::class);

        $context->set($firstTenant);
        $firstTenant->domains()->create([
            'host' => 'first-store.beta-bos.test',
            'type' => 'subdomain',
            'verification_token' => 'first-token',
        ]);

        $context->set($secondTenant);
        $secondTenant->domains()->create([
            'host' => 'second-store.beta-bos.test',
            'type' => 'subdomain',
            'verification_token' => 'second-token',
        ]);

        $context->set($firstTenant);

        $this->assertSame(['first-store.beta-bos.test'], Domain::query()->pluck('host')->all());
        $this->assertSame(2, Domain::withoutGlobalScopes()->count());
    }
}
