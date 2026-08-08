<?php

namespace App\Services;

use App\Contracts\HashChainService as HashChainServiceInterface;
use App\Models\AuditLog;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Records sensitive operations (role changes, domain updates, settings,
 * payment/order status, credential changes, data export/delete) into the
 * append-only audit_logs table.
 *
 * Each record is linked into a per-tenant hash chain via `previous_hash`.
 *
 * Credentials and sensitive payloads are never logged. Redaction happens
 * before the record is persisted.
 */
class AuditLogger
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly HashChainServiceInterface $hashChain,
        private readonly AuditPayloadSanitizer $sanitizer,
    ) {}

    /**
     * @param  array<string, mixed>|null  $before  Sanitised snapshot before mutation.
     * @param  array<string, mixed>|null  $after  Sanitised snapshot after mutation.
     */
    public function log(
        string $event,
        string $subjectType,
        int|string|null $subjectId,
        ?array $before = null,
        ?array $after = null,
        ?Request $request = null,
    ): AuditLog {
        $beforePayload = $this->sanitizer->sanitize($before);
        $afterPayload = $this->sanitizer->sanitize($after);

        $user = Auth::user();
        $req = $request ?? request();

        $tenantId = $this->context->hasTenant() ? $this->context->id() : null;
        $previousHash = $tenantId !== null
            ? $this->hashChain->previousHash($tenantId, 'audit_logs')
            : null;

        $audit = new AuditLog;

        $audit->forceFill([
            'tenant_id' => $tenantId,
            'actor_id' => $user?->getKey(),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before_json' => $this->sanitizer->sanitize($before),
            'after_json' => $this->sanitizer->sanitize($after),
            'ip' => $this->sanitizer->sanitizeMixed($req?->ip()),
            'request_id' => $this->sanitizer->sanitizeMixed($req?->header('X-Request-Id')),
            'occurred_at' => now(),
            'previous_hash' => $previousHash,
        ]);

        $audit->save();

        return $audit;
    }
}
