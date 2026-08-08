<?php

namespace App\Services;

use App\Contracts\HashChainService as HashChainServiceInterface;
use App\Models\ActivityEvent;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;

/**
 * Records business and customer events into the append-only activity_events
 * table, maintaining a per-tenant hash chain.
 */
class ActivityEventService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly HashChainServiceInterface $hashChain,
    ) {}

    /**
     * Record an activity event with hash chain linkage.
     *
     * @param  string  $name  Versioned event name, e.g. "order.placed.v1".
     * @param  string|null  $actorType  E.g. "User", "Customer", "System".
     * @param  array<string, mixed>|null  $metadata
     */
    public function record(
        string $name,
        ?string $actorType = null,
        int|string|null $actorId = null,
        int|string|null $customerId = null,
        ?array $metadata = null,
        ?Request $request = null,
    ): ActivityEvent {
        if (! $this->context->hasTenant()) {
            throw new \LogicException('Activity events require a tenant context.');
        }

        $tenantId = $this->context->id();
        $req = $request ?? request();

        $previousHash = $this->hashChain->previousHash($tenantId, 'activity_events');

        $event = new ActivityEvent;

        $event->forceFill([
            'tenant_id' => $tenantId,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'customer_id' => $customerId,
            'name' => $name,
            'occurred_at' => now(),
            'metadata_json' => $metadata,
            'request_id' => $req?->header('X-Request-Id'),
            'previous_hash' => $previousHash,
        ]);

        $event->save();

        return $event;
    }
}
