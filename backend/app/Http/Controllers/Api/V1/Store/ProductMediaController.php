<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\MediaFinalizeRequest;
use App\Http\Requests\MediaReorderRequest;
use App\Http\Requests\MediaStoreRequest;
use App\Http\Requests\UploadIntentRequest;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductMedia;
use App\Models\TenantStorageEndpoint;
use App\Services\AuditLogger;
use App\Services\BridgeSignatureService;
use App\Services\MediaStorageService;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ProductMediaController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly MediaStorageService $mediaStorage,
        private readonly BridgeSignatureService $bridgeSignature,
        private readonly TenantContext $tenantContext,
    ) {}

    public function index(Product $product): JsonResponse
    {
        $media = $product->mediaAssets()
            ->get()
            ->map(fn (MediaAsset $asset) => $this->serializeMedia($asset));

        return response()->json(['media' => $media]);
    }

    public function store(MediaStoreRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();

        try {
            $metadata = $this->mediaStorage->prepareUpload(
                $validated['file'],
                $validated['visibility'] ?? 'public',
            );

            $asset = DB::transaction(function () use ($product, $metadata, $request): MediaAsset {
                $asset = MediaAsset::create([
                    'collection' => 'product',
                    'original_name' => $metadata['original_name'],
                    'mime_type' => $metadata['mime_type'],
                    'size' => $metadata['size'],
                    'storage_key' => $metadata['storage_key'],
                    'storage_driver' => $metadata['storage_driver'],
                    'storage_endpoint_id' => $metadata['storage_endpoint_id'] ?? null,
                    'object_id' => $metadata['object_id'] ?? null,
                    'version' => $metadata['version'] ?? 1,
                    'sha256' => $metadata['sha256'],
                    'signature' => $metadata['signature'] ?? null,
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
                $this->mediaStorage->deleteStorageObject(
                    $metadata['storage_key'],
                    $metadata['storage_driver'],
                    $metadata['storage_endpoint_id'] ?? null,
                );
            }

            throw ValidationException::withMessages(['file' => [$exception->getMessage()]]);
        } catch (\Throwable $exception) {
            if (isset($metadata)) {
                $this->mediaStorage->deleteStorageObject(
                    $metadata['storage_key'],
                    $metadata['storage_driver'],
                    $metadata['storage_endpoint_id'] ?? null,
                );
            }

            throw $exception;
        }
    }

    public function uploadIntent(UploadIntentRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();
        $tenantId = $this->tenantContext->id();

        if ((int) $product->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        $endpoint = TenantStorageEndpoint::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->firstOrFail();

        $objectId = (string) Str::orderedUuid();
        $timestamp = (string) time();
        $path = '/media/'.$objectId;
        $sha256 = $validated['sha256'];
        $size = (int) $validated['size'];
        $mime = $validated['mime_type'];
        $visibility = $validated['visibility'] ?? 'public';

        $signature = $this->bridgeSignature->sign(
            $endpoint->secret,
            'POST',
            $path,
            $timestamp,
            $objectId,
            $sha256,
            $size,
        );

        $uploadUrl = rtrim($endpoint->endpoint_url, '/').$path;

        return response()->json([
            'object_id' => $objectId,
            'upload_url' => $uploadUrl,
            'headers' => [
                'X-Beta-Bos-Tenant' => (string) $tenantId,
                'X-Beta-Bos-Object' => $objectId,
                'X-Beta-Bos-Timestamp' => $timestamp,
                'X-Beta-Bos-Signature' => $signature,
            ],
            'max_bytes' => (int) config('media.max_upload_bytes', 5_242_880),
            'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
            'expires_in' => 300,
            'visibility' => $visibility,
        ], 201);
    }

    public function finalize(MediaFinalizeRequest $request, Product $product): JsonResponse
    {
        $validated = $request->validated();
        $tenantId = $this->tenantContext->id();

        if ((int) $product->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        $endpoint = TenantStorageEndpoint::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->firstOrFail();

        $objectId = $validated['object_id'];
        $sha256 = $validated['sha256'];
        $size = (int) $validated['size'];
        $mime = $validated['mime_type'];
        $version = (int) $validated['version'];

        try {
            $this->bridgeSignature->verifyBridgeMetadata(
                $endpoint->secret,
                (string) $tenantId,
                $objectId,
                $sha256,
                $size,
                $mime,
                $version,
                $validated['signature'],
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['signature' => [$exception->getMessage()]]);
        }

        $asset = DB::transaction(function () use ($request, $product, $validated, $endpoint, $objectId, $sha256, $size, $mime, $version): MediaAsset {
            $asset = MediaAsset::create([
                'collection' => 'product',
                'original_name' => basename($validated['object_id']),
                'mime_type' => $mime,
                'size' => $size,
                'storage_key' => $objectId,
                'storage_driver' => 'remote',
                'storage_endpoint_id' => $endpoint->id,
                'object_id' => $objectId,
                'version' => $version,
                'sha256' => $sha256,
                'signature' => $validated['signature'],
                'status' => 'active',
                'visibility' => $validated['visibility'] ?? 'public',
                'uuid' => $objectId,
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
                ['media_asset_id' => $asset->id, 'uuid' => $asset->uuid, 'method' => 'direct_bridge'],
                $request,
            );

            return $asset;
        });

        return response()->json($this->serializeMedia($asset), 201);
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

    public function reorder(MediaReorderRequest $request, Product $product): JsonResponse
    {
        $data = $request->validated();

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
            'preview_url' => $asset->visibility === 'public' ? url('/api/v1/media/'.$asset->id) : null,
        ];
    }
}
