<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiKey extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'key_hash',
        'key_prefix',
        'scopes',
        'last_used_at',
        'expires_at',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'scopes' => 'array',
        'expires_at' => 'datetime',
        'last_used_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public static function generateKey(): string
    {
        $random = bin2hex(random_bytes(24)); // 48 chars
        $prefix = 'sk_live_';

        return $prefix.$random;
    }

    public static function hashKey(string $key): string
    {
        return hash('sha256', $key);
    }

    public function verifyKey(string $key): bool
    {
        return hash_equals($this->key_hash, self::hashKey($key));
    }

    public function isValid(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->expires_at && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function recordUsage(): void
    {
        $this->update(['last_used_at' => now()]);
    }
}
