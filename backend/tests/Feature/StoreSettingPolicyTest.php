<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\StoreSettingPolicy;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreSettingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_owner_or_manager_can_update_a_setting_in_the_resolved_tenant(): void
    {
        $tenant = Tenant::query()->create(['slug' => 'policy-store', 'name' => 'Policy Store']);
        $owner = User::factory()->create();
        $editor = User::factory()->create();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $tenant->memberships()->create(['user_id' => $owner->id, 'role' => MembershipRole::TenantOwner, 'status' => 'active']);
        $tenant->memberships()->create(['user_id' => $editor->id, 'role' => MembershipRole::ContentEditor, 'status' => 'active']);
        $setting = $tenant->settings()->create(['key' => 'store.name', 'value_json' => ['value' => 'Policy Store']]);

        $policy = app(StoreSettingPolicy::class);

        $this->assertTrue($policy->update($owner, $setting));
        $this->assertFalse($policy->update($editor, $setting));
    }
}
