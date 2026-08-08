<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreSetting extends Model
{
    use BelongsToTenant;

    protected $primaryKey = null;

    public $incrementing = false;

    protected $fillable = ['tenant_id', 'key', 'value_json', 'updated_by'];

    protected function casts(): array
    {
        return ['value_json' => 'array'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
