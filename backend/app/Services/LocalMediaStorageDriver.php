<?php

namespace App\Services;

use App\Contracts\MediaStorageDriver;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

class LocalMediaStorageDriver implements MediaStorageDriver
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(private readonly TenantContext $context) {}

    /**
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

    public function deleteStorageObject(string $storageKey, string $driver = 'local', ?int $storageEndpointId = null): void
    {
        Storage::disk($driver === 'local' ? config('media.disk', 'local') : $driver)->delete($storageKey);
    }

    private function assertAllowedFile(UploadedFile $file): string
    {
        try {
            $mime = $file->getMimeType();
        } catch (\Throwable) {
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
            $mime = $map[$extension] ?? null;
        }

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported file type.');
        }

        if ($file->getSize() > (int) config('media.max_upload_bytes', 5_242_880)) {
            throw new InvalidArgumentException('File exceeds maximum allowed size.');
        }

        return $mime;
    }
}
