<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\MediaAssetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class MediaAsset extends Model
{
    /** @use HasFactory<MediaAssetFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'collection',
        'original_name',
        'mime_type',
        'size',
        'storage_key',
        'storage_driver',
        'storage_endpoint_id',
        'sha256',
        'object_id',
        'version',
        'signature',
        'status',
        'visibility',
    ];

    protected $hidden = [
        'storage_key',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $asset): void {
            if (empty($asset->uuid)) {
                $asset->uuid = (string) Str::orderedUuid();
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'product_media')
            ->using(ProductMedia::class)
            ->withPivot(['sort_order'])
            ->withTimestamps();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function storageEndpoint(): BelongsTo
    {
        return $this->belongsTo(TenantStorageEndpoint::class, 'storage_endpoint_id');
    }
}
