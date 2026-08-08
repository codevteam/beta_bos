<?php

namespace App\Models;

use App\Enums\SignatureAlgorithm;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegritySignature extends Model
{
    use BelongsToTenant;

    public const CREATED_AT = null;

    public const UPDATED_AT = null;

    protected $guarded = [
        'id',
        'tenant_id',
        'subject_type',
        'subject_id',
        'version',
        'digest',
        'algorithm',
        'key_id',
        'signature',
        'signed_at',
    ];

    protected function casts(): array
    {
        return [
            'algorithm' => SignatureAlgorithm::class,
            'signed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
