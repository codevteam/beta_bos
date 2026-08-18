<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserIdentity extends Model
{
    /** @use HasFactory<UserIdentityFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'tenant_id',
        'identity_key',
        'type',
        'status',
        'preferences',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'preferences' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function preferences(): HasMany
    {
        return $this->hasMany(NotificationPreference::class, 'user_identity_id');
    }

    public function isPlatform(): bool
    {
        return $this->tenant_id === null && $this->type === 'platform';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
