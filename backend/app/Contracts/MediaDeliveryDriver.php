<?php

namespace App\Contracts;

use App\Models\MediaAsset;
use Symfony\Component\HttpFoundation\Response;

interface MediaDeliveryDriver
{
    public function response(MediaAsset $asset): Response;
}
