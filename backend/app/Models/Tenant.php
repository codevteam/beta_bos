<?php

namespace App\Models;

use App\Enums\TenantStatus;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = ['slug', 'name', 'status'];

    protected function casts(): array
    {
        return ['status' => TenantStatus::class];
    }

    public function store(): HasOne
    {
        return $this->hasOne(Store::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    public function settings(): HasMany
    {
        return $this->hasMany(StoreSetting::class);
    }

    public function storageEndpoints(): HasMany
    {
        return $this->hasMany(TenantStorageEndpoint::class);
    }

    public function gateways(): HasMany
    {
        return $this->hasMany(Gateway::class);
    }
}
