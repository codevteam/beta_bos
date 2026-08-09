<?php

namespace App\Services;

use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MediaStorageService
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(private readonly TenantContext $context) {}

    /**
     * Validate the file and write it to storage without creating DB records.
     *
     * @return array{storage_key: string, storage_driver: string, mime_type: string, size: int, sha256: string, original_name: string, uuid: string, visibility: string}
     */
    public function prepareUpload(UploadedFile $file, string $visibility = 'public'): array
    {
        $mime = $this->assertAllowedFile($file);

        $tenantId = $this->context->id();
        $uuid = (string) Str::orderedUuid();

        $extension = strtolower($file->getClientOriginalExtension() ?? '');
        if ($extension === '') {
            $extension = match ($mime) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => 'bin',
            };
        }

        $storageKey = sprintf('%d/media/%s.%s', $tenantId, $uuid, $extension);
        $disk = config('media.disk', 'local');
        $driver = config('media.driver', 'local');

        $contents = file_get_contents($file->getRealPath());
        if ($contents === false) {
            throw new InvalidArgumentException('Unable to read uploaded file.');
        }

        $stored = Storage::disk($disk)->put($storageKey, $contents);

        if ($stored === false) {
            throw new InvalidArgumentException('Unable to write uploaded file.');
        }

        return [
            'storage_key' => $storageKey,
            'storage_driver' => $driver,
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'sha256' => hash('sha256', $contents),
            'original_name' => $file->getClientOriginalName(),
            'uuid' => $uuid,
            'visibility' => $visibility,
        ];
    }

    /**
     * Store an uploaded file, create a media asset, and attach it to the product.
     */
    public function uploadForProduct(Product $product, UploadedFile $file, string $visibility = 'public'): MediaAsset
    {
        $metadata = $this->prepareUpload($file, $visibility);

        $asset = MediaAsset::create([
            'collection' => 'product',
            'original_name' => $metadata['original_name'],
            'mime_type' => $metadata['mime_type'],
            'size' => $metadata['size'],
            'storage_key' => $metadata['storage_key'],
            'storage_driver' => $metadata['storage_driver'],
            'sha256' => $metadata['sha256'],
            'status' => 'active',
            'visibility' => $metadata['visibility'],
            'uuid' => $metadata['uuid'],
        ]);

        $nextSort = (int) ProductMedia::query()
            ->where('product_id', $product->id)
            ->max('sort_order') + 1;

        $product->mediaAssets()->attach($asset->id, [
            'tenant_id' => $this->context->id(),
            'sort_order' => $nextSort,
        ]);

        return $asset->fresh();
    }

    public function detachFromProduct(Product $product, MediaAsset $mediaAsset): void
    {
        $product->mediaAssets()->detach($mediaAsset->id);

        if (! $mediaAsset->products()->exists()) {
            $mediaAsset->update(['status' => 'deleted']);
        }
    }

    public function deleteStorageObject(string $storageKey, string $disk = 'local'): void
    {
        Storage::disk($disk)->delete($storageKey);
    }

    /**
     * @param  list<int>  $mediaAssetIds  Ordered list of media asset IDs.
     */
    public function reorderProductMedia(Product $product, array $mediaAssetIds): void
    {
        $uniqueIds = array_values(array_unique($mediaAssetIds));

        if (count($uniqueIds) !== count($mediaAssetIds)) {
            throw new InvalidArgumentException('Reorder payload must not contain duplicate media IDs.');
        }

        $attachedIds = $product->mediaAssets()->pluck('media_assets.id')->all();

        $externalIds = array_diff($uniqueIds, $attachedIds);
        if ($externalIds !== []) {
            $existingExternal = MediaAsset::query()
                ->whereIn('id', $externalIds)
                ->where('tenant_id', $product->tenant_id)
                ->exists();

            if ($existingExternal) {
                abort(404);
            }

            throw new InvalidArgumentException('Reorder payload must include all attached media IDs.');
        }

        if (count($uniqueIds) !== count($attachedIds)) {
            throw new InvalidArgumentException('Reorder payload must include all attached media IDs.');
        }

        foreach ($uniqueIds as $index => $mediaAssetId) {
            ProductMedia::query()
                ->where('product_id', $product->id)
                ->where('media_asset_id', $mediaAssetId)
                ->update(['sort_order' => $index]);
        }
    }

    private function assertAllowedFile(UploadedFile $file): string
    {
        try {
            $mime = $file->getMimeType();
        } catch (\Throwable $e) {
            $mime = null;
        }

        if ($mime === null) {
            $extension = strtolower($file->getClientOriginalExtension() ?? '');

            $map = [
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                'webp' => 'image/webp',
            ];

            if (! array_key_exists($extension, $map)) {
                throw new InvalidArgumentException('Unsupported file type.');
            }

            $mime = $map[$extension];
        }

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported file type.');
        }

        $maxBytes = (int) config('media.max_upload_bytes', 5_242_880);
        if ($file->getSize() > $maxBytes) {
            throw new InvalidArgumentException('File exceeds maximum allowed size.');
        }

        return $mime;
    }
}
