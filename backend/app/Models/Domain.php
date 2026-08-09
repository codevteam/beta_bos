<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\DomainFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Domain extends Model
{
    /** @use HasFactory<DomainFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = ['tenant_id', 'host', 'type', 'is_primary', 'verification_token', 'verified_at', 'status'];

    protected $casts = ['is_primary' => 'boolean', 'verified_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
