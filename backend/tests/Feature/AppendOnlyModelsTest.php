<?php

namespace Tests\Feature;

use App\Enums\SignatureAlgorithm;
use App\Models\ActivityEvent;
use App\Models\AuditLog;
use App\Models\IntegritySignature;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class AppendOnlyModelsTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_append_only_models_do_not_allow_mass_assignment_for_sensitive_fields(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $activity = new ActivityEvent([
            'name' => 'test.event',
            'previous_hash' => 'abc',
        ]);

        $activity->save();

        $this->assertNotNull($activity->id);
        $this->assertNull($activity->previous_hash);

        $context->clear();
    }

    public function test_audit_log_mass_assignment_cannot_override_append_only_fields(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $audit = new AuditLog;
        $audit->fill(['previous_hash' => 'abc']);
        $this->assertNull($audit->previous_hash);

        $audit->forceFill([
            'event' => 'test',
            'subject_type' => 'App\Models\Product',
            'subject_id' => 3,
        ]);
        $audit->save();

        $this->assertNull($audit->previous_hash);

        $context->clear();
    }

    public function test_integrity_signature_mass_assignment_cannot_override_signed_fields(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $signature = new IntegritySignature;
        $signature->fill(['digest' => 'abc']);
        $this->assertNull($signature->digest);

        $signature->forceFill([
            'subject_type' => 'App\Models\Product',
            'subject_id' => 3,
            'version' => 1,
            'digest' => 'digest',
            'algorithm' => 'ed25519',
            'key_id' => 'key',
            'signature' => 'sig',
        ]);
        $signature->save();

        $this->assertSame(SignatureAlgorithm::Ed25519, $signature->algorithm);

        $context->clear();
    }
}
