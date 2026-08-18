<?php

namespace Tests\Unit;

use App\Contracts\MediaStorageDriver;
use App\Services\MediaStorageService;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MediaStorageDriverContractTest extends TestCase
{
    #[Test]
    public function media_service_delegates_upload_and_delete_to_the_bound_driver(): void
    {
        $driver = new class implements MediaStorageDriver
        {
            public bool $deleted = false;

            public function prepareUpload(UploadedFile $file, string $visibility = 'public'): array
            {
                return [
                    'storage_key' => 'remote/object-1',
                    'storage_driver' => 'remote',
                    'mime_type' => 'image/png',
                    'size' => 12,
                    'sha256' => str_repeat('a', 64),
                    'original_name' => 'image.png',
                    'uuid' => '00000000-0000-0000-0000-000000000001',
                    'visibility' => $visibility,
                ];
            }

            public function deleteStorageObject(string $storageKey, string $driver = 'local', ?int $storageEndpointId = null): void
            {
                $this->deleted = $storageKey === 'remote/object-1' && $driver === 'remote';
            }
        };

        $this->app->instance(MediaStorageDriver::class, $driver);
        $service = new MediaStorageService($this->app->make(TenantContext::class));

        $metadata = $service->prepareUpload(UploadedFile::fake()->image('image.png'), 'private');
        $service->deleteStorageObject($metadata['storage_key'], $metadata['storage_driver']);

        $this->assertSame('remote', $metadata['storage_driver']);
        $this->assertSame('private', $metadata['visibility']);
        $this->assertTrue($driver->deleted);
    }
}
