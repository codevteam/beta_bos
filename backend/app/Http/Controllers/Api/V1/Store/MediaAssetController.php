<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class MediaAssetController extends Controller
{
    public function show(Request $request, MediaAsset $mediaAsset): Response
    {
        $tenantId = app(TenantContext::class)->id();

        if ((int) $mediaAsset->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        if ($mediaAsset->visibility !== 'public') {
            abort(404);
        }

        $isAttachedToActive = Product::query()
            ->whereHas('mediaAssets', function ($query) use ($mediaAsset): void {
                $query->where('media_assets.id', $mediaAsset->id);
            })
            ->where('status', 'active')
            ->exists();

        if (! $isAttachedToActive) {
            abort(404);
        }

        $disk = Storage::disk($mediaAsset->storage_driver ?? config('media.disk', 'local'));

        if (! $disk->exists($mediaAsset->storage_key)) {
            abort(404);
        }

        return $disk->response($mediaAsset->storage_key, $mediaAsset->original_name, [
            'Content-Type' => $mediaAsset->mime_type,
        ]);
    }

    public function signedUrl(Request $request, MediaAsset $mediaAsset): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        if ((int) $mediaAsset->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        if ($mediaAsset->visibility !== 'private') {
            throw new InvalidArgumentException('Signed URLs are only available for private media.');
        }

        $expires = now()->addMinutes(30)->timestamp;
        $payload = $mediaAsset->id.'|'.$expires;
        $sig = hash_hmac('sha256', $payload, config('app.key'));

        $url = url('/api/v1/media/'.$mediaAsset->id.'/download?expires='.$expires.'&sig='.$sig);

        return response()->json([
            'url' => $url,
            'expires' => $expires,
        ]);
    }

    public function download(Request $request, MediaAsset $mediaAsset): Response
    {
        $tenantId = app(TenantContext::class)->id();

        if ((int) $mediaAsset->tenant_id !== (int) $tenantId) {
            abort(404);
        }

        if ($mediaAsset->visibility !== 'private') {
            abort(404);
        }

        $expires = $request->query('expires');
        $sig = $request->query('sig');

        if ($expires === null || $sig === null || now()->timestamp > (int) $expires) {
            abort(403);
        }

        $payload = $mediaAsset->id.'|'.$expires;
        $expected = hash_hmac('sha256', $payload, config('app.key'));

        if (! hash_equals($expected, $sig)) {
            abort(403);
        }

        $disk = Storage::disk($mediaAsset->storage_driver ?? config('media.disk', 'local'));

        if (! $disk->exists($mediaAsset->storage_key)) {
            abort(404);
        }

        return $disk->response($mediaAsset->storage_key, $mediaAsset->original_name, [
            'Content-Type' => $mediaAsset->mime_type,
        ]);
    }
}
