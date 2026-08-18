<?php

namespace App\Services;

use App\Models\MediaAsset;
use Symfony\Component\HttpFoundation\Response;

class MediaDeliveryService
{
    public function response(MediaAsset $asset): Response
    {
        if ($asset->storage_driver === 'remote') {
            return app(RemoteMediaStorageDriver::class)->response($asset);
        }

        return app(LocalMediaDeliveryDriver::class)->response($asset);
    }
}
