<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GatewayNonce extends Model
{
    /** @use HasFactory<GatewayNonceFactory> */
    use HasFactory;

    protected $fillable = ['gateway_id', 'nonce', 'expires_at', 'used_at'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(Gateway::class);
    }
}
