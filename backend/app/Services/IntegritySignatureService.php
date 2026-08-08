<?php

namespace App\Services;

use App\Models\IntegritySignature;
use App\Tenancy\TenantContext;

class IntegritySignatureService
{
    public function __construct(private readonly TenantContext $context) {}

    public function record(
        string $subjectType,
        int|string $subjectId,
        int $version,
        string $digest,
        string $algorithm,
        string $keyId,
        string $signature,
        ?\DateTimeInterface $signedAt = null,
    ): IntegritySignature {
        $tenantId = $this->context->hasTenant() ? $this->context->id() : null;

        $record = new IntegritySignature;

        $record->forceFill([
            'tenant_id' => $tenantId,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'version' => $version,
            'digest' => $digest,
            'algorithm' => $algorithm,
            'key_id' => $keyId,
            'signature' => $signature,
            'signed_at' => $signedAt ?? now(),
        ]);

        $record->save();

        return $record;
    }
}
