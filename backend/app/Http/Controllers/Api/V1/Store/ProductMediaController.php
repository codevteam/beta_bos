<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Services\AuditLogger;
use App\Services\MediaStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ProductMediaController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorageService $mediaStorage,
    ) {}

    public function index(Product $product): JsonResponse
    {
        $media = $product->mediaAssets()
            ->get()
            ->map(fn (MediaAsset $asset) => $this->serializeMedia($asset));

        return response()->json(['media' => $media]);
    }

    public function store(Request $request, Product $product): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
            'visibility' => ['nullable', 'string', 'in:public,private'],
        ]);

        try {
            $metadata = $this->mediaStorage->prepareUpload(
                $request->file('file'),
                $request->input('visibility', 'public'),
            );

            $asset = DB::transaction(function () use ($product, $metadata, $request): MediaAsset {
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
                    'tenant_id' => $product->tenant_id,
                    'sort_order' => $nextSort,
                ]);

                $this->audit->log(
                    'product_media.attached',
                    Product::class,
                    $product->id,
                    null,
                    ['media_asset_id' => $asset->id, 'uuid' => $asset->uuid],
                    $request,
                );

                return $asset;
            });

            return response()->json($this->serializeMedia($asset), 201);
        } catch (InvalidArgumentException $exception) {
            if (isset($metadata)) {
                $this->mediaStorage->deleteStorageObject($metadata['storage_key'], $metadata['storage_driver']);
            }

            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        } catch (\Throwable $exception) {
            if (isset($metadata)) {
                $this->mediaStorage->deleteStorageObject($metadata['storage_key'], $metadata['storage_driver']);
            }

            throw $exception;
        }
    }

    public function destroy(Request $request, Product $product, MediaAsset $mediaAsset): JsonResponse
    {
        if (! $product->mediaAssets()->whereKey($mediaAsset->id)->exists()) {
            abort(404);
        }

        DB::transaction(function () use ($product, $mediaAsset, $request): void {
            $this->mediaStorage->detachFromProduct($product, $mediaAsset);

            $this->audit->log(
                'product_media.detached',
                Product::class,
                $product->id,
                ['media_asset_id' => $mediaAsset->id],
                null,
                $request,
            );
        });

        return response()->json(['status' => 'detached']);
    }

    public function reorder(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'media_asset_ids' => ['required', 'array', 'min:1'],
            'media_asset_ids.*' => ['integer'],
        ]);

        DB::transaction(function () use ($product, $data, $request): void {
            try {
                $this->mediaStorage->reorderProductMedia($product, $data['media_asset_ids']);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['media_asset_ids' => [$exception->getMessage()]]);
            }

            $this->audit->log(
                'product_media.reordered',
                Product::class,
                $product->id,
                null,
                ['media_asset_ids' => $data['media_asset_ids']],
                $request,
            );
        });

        return response()->json([
            'media' => $product->mediaAssets()->get()->map(fn (MediaAsset $asset) => $this->serializeMedia($asset)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeMedia(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'uuid' => $asset->uuid,
            'original_name' => $asset->original_name,
            'mime_type' => $asset->mime_type,
            'size' => $asset->size,
            'visibility' => $asset->visibility,
            'status' => $asset->status,
            'sort_order' => $asset->pivot->sort_order ?? 0,
        ];
    }
}
