<?php

namespace Tests\Unit;

use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\TenantStorageEndpoint;
use App\Services\BridgeSignatureService;
use App\Services\RemoteMediaStorageDriver;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RemoteMediaStorageDriverTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function upload_requires_the_bridge_to_return_matching_content_metadata(): void
    {
        $tenant = $this->createTenantWithContext('remote-media');
        $endpoint = TenantStorageEndpoint::create([
            'endpoint_url' => 'https://media.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => 'bridge-secret',
            'status' => 'active',
        ]);
        $file = UploadedFile::fake()->image('product.png', 10, 10);
        $hash = hash_file('sha256', $file->getRealPath());

        Http::fake(function ($request) use ($file, $hash) {
            return Http::response([
                'object_id' => $request->header('X-Beta-Bos-Object')[0],
                'sha256' => $hash,
                'size' => $file->getSize(),
                'mime_type' => 'image/png',
                'version' => 1,
                'signature' => 'bridge-signature',
            ], 201);
        });

        $metadata = (new RemoteMediaStorageDriver(app(TenantContext::class), app(BridgeSignatureService::class)))
            ->prepareUpload($file);

        $this->assertNotSame('', $metadata['storage_key']);
        $this->assertSame($endpoint->id, $metadata['storage_endpoint_id']);
        $this->assertSame($hash, $metadata['sha256']);
        $this->assertSame('remote', $metadata['storage_driver']);

        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://media.example.test/bridge/media/')
            && $request->hasHeader('X-Beta-Bos-Signature'));
    }

    #[Test]
    public function upload_rejects_metadata_that_does_not_match_the_local_file(): void
    {
        $this->createTenantWithContext('remote-media-mismatch');
        TenantStorageEndpoint::create([
            'endpoint_url' => 'https://media.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => 'bridge-secret',
            'status' => 'active',
        ]);

        Http::fake([
            'https://media.example.test/bridge/media/*' => Http::response([
                'object_id' => 'object-mismatch',
                'sha256' => str_repeat('0', 64),
                'size' => 1,
                'mime_type' => 'image/png',
                'version' => 1,
                'signature' => 'bridge-signature',
            ], 201),
        ]);

        $this->expectException(InvalidArgumentException::class);
        (new RemoteMediaStorageDriver(app(TenantContext::class), app(BridgeSignatureService::class)))
            ->prepareUpload(UploadedFile::fake()->image('product.png'));
    }

    #[Test]
    public function delivery_reads_from_the_asset_endpoint_and_verifies_hash(): void
    {
        $tenant = $this->createTenantWithContext('remote-media-delivery');
        $endpoint = TenantStorageEndpoint::create([
            'endpoint_url' => 'https://media.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => 'bridge-secret',
            'status' => 'active',
        ]);
        $content = 'image-content';
        $hash = hash('sha256', $content);
        $asset = MediaAsset::factory()->create([
            'tenant_id' => $tenant->id,
            'storage_driver' => 'remote',
            'storage_endpoint_id' => $endpoint->id,
            'storage_key' => 'object-123456789',
            'object_id' => 'object-123456789',
            'mime_type' => 'image/png',
            'size' => strlen($content),
            'sha256' => $hash,
        ]);

        Http::fake([
            'https://media.example.test/bridge/media/*' => Http::response($content, 200, [
                'X-Beta-Bos-Sha256' => $hash,
            ]),
        ]);

        $response = (new RemoteMediaStorageDriver(app(TenantContext::class), app(BridgeSignatureService::class)))->response($asset);

        $this->assertSame($content, $response->getContent());
        Http::assertSent(fn ($request) => $request->url() === 'https://media.example.test/bridge/media/object-123456789'
            && $request->header('X-Beta-Bos-Tenant')[0] === (string) $tenant->id
            && $request->header('X-Beta-Bos-Signature') !== []);
    }

    private function createTenantWithContext(string $slug): object
    {
        $tenant = Tenant::factory()->create(['slug' => $slug]);
        app(TenantContext::class)->set($tenant);

        return $tenant;
    }
}
