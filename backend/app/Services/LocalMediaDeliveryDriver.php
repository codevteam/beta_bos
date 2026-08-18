<?php

namespace App\Services;

use App\Contracts\MediaDeliveryDriver;
use App\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class LocalMediaDeliveryDriver implements MediaDeliveryDriver
{
    public function response(MediaAsset $asset): Response
    {
        $disk = Storage::disk($asset->storage_driver ?: config('media.disk', 'local'));

        if (! $disk->exists($asset->storage_key)) {
            abort(404);
        }

        return $disk->response($asset->storage_key, $asset->original_name, [
            'Content-Type' => $asset->mime_type,
        ]);
    }
}
