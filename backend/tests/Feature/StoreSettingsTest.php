<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_list_and_update_settings(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();
        $host = $this->tenantHost();

        $this->tenantRequest('get', '/api/v1/store/settings', token: $token)
            ->assertOk();

        $this->tenantRequest('patch', '/api/v1/store/settings/contact_email', [
            'value' => ['email' => 'shop@example.test'],
        ], $token)
            ->assertOk()
            ->assertJsonPath('key', 'contact_email')
            ->assertJsonPath('value.email', 'shop@example.test');

        $this->assertDatabaseHas('store_settings', [
            'tenant_id' => $tenant->id,
            'key' => 'contact_email',
        ]);
    }

    public function test_order_operator_cannot_update_settings(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::OrderOperator);

        $this->tenantRequest('patch', '/api/v1/store/settings/foo', [
            'value' => ['a' => 1],
        ], $token)->assertForbidden();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/settings')
            ->assertUnauthorized();
    }

    public function test_member_of_other_tenant_cannot_see_settings(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('get', '/api/v1/store/settings', token: $tokenB, host: $hostA)
            ->assertForbidden();
    }

    // ── Audit log regression tests ────────────────────────────────────

    /**
     * Updating a setting writes a numeric subject_id (the tenant_id).
     */
    public function test_setting_update_writes_numeric_subject_id(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();

        $this->tenantRequest('patch', '/api/v1/store/settings/contact_email', [
            'value' => ['email' => 'shop@example.test'],
        ], $token)->assertOk();

        // Query without the BelongsToTenant global scope to verify raw data.
        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('event', 'store_setting.updated')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit, 'Audit log entry must exist after setting update');
        $this->assertIsInt((int) $audit->subject_id, 'subject_id must be a numeric value');
        $this->assertEquals($tenant->id, (int) $audit->subject_id, 'subject_id must equal the tenant ID');
    }

    /**
     * The setting key is preserved in the audit metadata (after_json).
     */
    public function test_setting_key_preserved_in_audit_metadata(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();

        $this->tenantRequest('patch', '/api/v1/store/settings/business_hours', [
            'value' => ['opens' => '09:00', 'closes' => '18:00'],
        ], $token)->assertOk();

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('event', 'store_setting.updated')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertArrayHasKey('key', $audit->after_json);
        $this->assertEquals('business_hours', $audit->after_json['key']);
        $this->assertArrayHasKey('value_json', $audit->after_json);
    }

    /**
     * Audit log entries are scoped to the correct tenant.
     */
    public function test_audit_log_entry_is_tenant_scoped(): void
    {
        [$tenantA, $userA, , $tokenA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();
        [$tenantB, $userB, , $tokenB] = $this->setUpTenantMember();

        // Update setting on tenant A.
        $this->tenantRequest('patch', '/api/v1/store/settings/color', [
            'value' => ['primary' => '#FF0000'],
        ], $tokenA, $hostA)->assertOk();

        // Verify audit log belongs to tenant A only (bypass global scope).
        $auditA = AuditLog::withoutGlobalScope('tenant')
            ->where('event', 'store_setting.updated')
            ->where('tenant_id', $tenantA->id)
            ->count();
        $auditB = AuditLog::withoutGlobalScope('tenant')
            ->where('event', 'store_setting.updated')
            ->where('tenant_id', $tenantB->id)
            ->count();

        $this->assertGreaterThan(0, $auditA, 'Tenant A must have audit entry');
        $this->assertEquals(0, $auditB, 'Tenant B must have no audit entries');
    }

    /**
     * Audit metadata must not contain secrets, credentials, or raw password values.
     */
    public function test_audit_metadata_excludes_secrets_and_credentials(): void
    {
        [$tenant, $user, $membership, $token] = $this->setUpTenantMember();

        $this->tenantRequest('patch', '/api/v1/store/settings/contact_email', [
            'value' => ['email' => 'shop@example.test'],
        ], $token)->assertOk();

        $audit = AuditLog::withoutGlobalScope('tenant')
            ->where('event', 'store_setting.updated')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);

        $serialized = json_encode($audit->after_json);

        // Must not contain common secret patterns.
        $this->assertStringNotContainsString('password', $serialized);
        $this->assertStringNotContainsString('secret', $serialized);
        $this->assertStringNotContainsString('token', $serialized);
        $this->assertStringNotContainsString('api_key', $serialized);
    }
}
