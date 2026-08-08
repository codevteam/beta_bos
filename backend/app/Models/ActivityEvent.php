<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only event stream for business and customer operations.
 *
 * Events like login, product view, cart addition, checkout, order placement,
 * payment, notification dispatch, and inventory change are recorded here.
 * Each record is linked into a per-tenant hash chain via `previous_hash`.
 */
class ActivityEvent extends Model
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $guarded = [
        'id',
        'tenant_id',
        'actor_id',
        'actor_type',
        'customer_id',
        'event',
        'subject_type',
        'subject_id',
        'metadata_json',
        'occurred_at',
        'previous_hash',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'metadata_json' => 'array',
    ];

    /**
     * Prevent update and delete — the event stream is append-only.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Activity events are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Activity events are append-only and cannot be deleted.');
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}
