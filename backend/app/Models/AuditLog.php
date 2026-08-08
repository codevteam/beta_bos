<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $guarded = [
        'id',
        'tenant_id',
        'actor_id',
        'event',
        'subject_type',
        'subject_id',
        'before_json',
        'after_json',
        'ip',
        'request_id',
        'occurred_at',
        'previous_hash',
    ];

    protected function casts(): array
    {
        return ['before_json' => 'array', 'after_json' => 'array', 'occurred_at' => 'datetime'];
    }

    /**
     * Prevent update and delete — the audit log is append-only.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('Audit logs are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new \LogicException('Audit logs are append-only and cannot be deleted.');
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
