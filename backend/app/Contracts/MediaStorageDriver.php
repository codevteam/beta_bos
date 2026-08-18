<?php

namespace App\Contracts;

use Illuminate\Http\UploadedFile;

interface MediaStorageDriver
{
    /**
     * @return array{storage_key: string, storage_driver: string, mime_type: string, size: int, sha256: string, original_name: string, uuid: string, visibility: string}
     */
    public function prepareUpload(UploadedFile $file, string $visibility = 'public'): array;

    public function deleteStorageObject(string $storageKey, string $driver = 'local', ?int $storageEndpointId = null): void;
}
