<?php

namespace Tests\Feature;

use App\Contracts\IntegritySigner;
use App\Models\IntegritySignature;
use App\Services\IntegritySignatureService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class IntegritySignatureTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_can_sign_and_persist_integrity_signature(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $signer = app(IntegritySigner::class);
        $service = app(IntegritySignatureService::class);

        $payload = [
            'tenant_id' => $tenant->id,
            'subject_type' => 'Tenant',
            'subject_id' => $tenant->id,
            'version' => 1,
            'data' => ['status' => 'active'],
        ];

        $signResult = $signer->sign($payload);

        $service->record(
            'Tenant',
            $tenant->id,
            1,
            $signResult['digest'],
            'ed25519',
            $signResult['key_id'],
            $signResult['signature'],
        );

        $this->assertDatabaseHas('integrity_signatures', [
            'tenant_id' => $tenant->id,
            'subject_type' => 'Tenant',
            'subject_id' => $tenant->id,
            'version' => 1,
        ]);

        $context->clear();
    }

    public function test_can_verify_persisted_signature(): void
    {
        [$tenant] = $this->setUpTenantMember();
        $context = app(TenantContext::class);
        $context->set($tenant);

        $signer = app(IntegritySigner::class);
        $service = app(IntegritySignatureService::class);

        $payload = [
            'tenant_id' => $tenant->id,
            'subject_type' => 'Domain',
            'subject_id' => 99,
            'version' => 1,
            'data' => ['host' => 'example.ir'],
        ];

        $signResult = $signer->sign($payload);

        $service->record(
            'Domain',
            99,
            1,
            $signResult['digest'],
            'ed25519',
            $signResult['key_id'],
            $signResult['signature'],
        );

        $signature = IntegritySignature::first();
        $this->assertTrue($signer->verify(
            $payload,
            $signature->digest,
            $signature->signature,
            $signature->key_id,
        ));

        $context->clear();
    }
}
