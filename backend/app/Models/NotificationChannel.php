<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationChannel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'channel', 'provider', 'encrypted_config', 'status'];

    protected $hidden = ['encrypted_config'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
