<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Hash;

class Gateway extends Model
{
    /** @use HasFactory<GatewayFactory> */
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'public_id',
        'secret_hash',
        'secret_prefix',
        'name',
        'status',
        'scopes',
        'last_used_at',
        'expires_at',
    ];

    protected $casts = [
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function nonces(): HasMany
    {
        return $this->hasMany(GatewayNonce::class);
    }

    public static function generatePublicId(): string
    {
        return 'gw_'.bin2hex(random_bytes(16));
    }

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hashSecret(string $secret): string
    {
        return Hash::make($secret);
    }

    public function verifySecret(string $secret): bool
    {
        return Hash::check($secret, $this->secret_hash);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isValid(): bool
    {
        return $this->isActive() && ! $this->isExpired();
    }

    public function recordUsage(): void
    {
        $this->update(['last_used_at' => now()]);
    }

    public function hasScope(string $path): bool
    {
        if (empty($this->scopes)) {
            return true;
        }

        foreach ($this->scopes as $scope) {
            if (str_starts_with($path, $scope)) {
                return true;
            }
        }

        return false;
    }
}
