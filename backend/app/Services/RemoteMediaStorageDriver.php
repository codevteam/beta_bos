<?php

namespace App\Services;

use App\Contracts\MediaStorageDriver;
use App\Models\MediaAsset;
use App\Models\TenantStorageEndpoint;
use App\Tenancy\TenantContext;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class RemoteMediaStorageDriver implements MediaStorageDriver
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly BridgeSignatureService $bridgeSignature,
    ) {}

    /**
     * @return array{storage_key: string, storage_driver: string, storage_endpoint_id: int, object_id: string, version: int, signature: string, mime_type: string, size: int, sha256: string, original_name: string, uuid: string, visibility: string}
     */
    public function prepareUpload(UploadedFile $file, string $visibility = 'public'): array
    {
        $mime = $this->assertAllowedFile($file);
        $endpoint = $this->endpoint();
        $objectId = (string) Str::orderedUuid();
        $path = '/media/'.$objectId;
        $realPath = $file->getRealPath();
        $size = (int) $file->getSize();
        $sha256 = hash_file('sha256', $realPath);
        $timestamp = (string) time();
        $signature = $this->bridgeSignature->sign($endpoint->secret, 'POST', $path, $timestamp, $objectId, $sha256, $size);
        $handle = fopen($realPath, 'rb');

        if ($handle === false) {
            throw new InvalidArgumentException('Unable to read uploaded file.');
        }

        try {
            $response = Http::timeout(15)
                ->withoutRedirecting()
                ->withHeaders([
                    'X-Beta-Bos-Tenant' => (string) $this->context->id(),
                    'X-Beta-Bos-Object' => $objectId,
                    'X-Beta-Bos-Timestamp' => $timestamp,
                    'X-Beta-Bos-Signature' => $signature,
                ])
                ->attach('file', $handle, basename($file->getClientOriginalName()));

            $result = $response->post($this->endpointUrl($endpoint).$path);
        } finally {
            fclose($handle);
        }

        $this->assertSuccessful($result);
        $remote = $result->json();

        if (($remote['object_id'] ?? null) !== $objectId
            || ($remote['sha256'] ?? null) !== $sha256
            || (int) ($remote['size'] ?? -1) !== $size
            || ($remote['mime_type'] ?? null) !== $mime) {
            throw new InvalidArgumentException('Remote media metadata does not match the uploaded file.');
        }

        return [
            'storage_key' => $objectId,
            'storage_driver' => 'remote',
            'storage_endpoint_id' => $endpoint->id,
            'object_id' => $objectId,
            'version' => (int) ($remote['version'] ?? 1),
            'signature' => (string) ($remote['signature'] ?? ''),
            'mime_type' => $mime,
            'size' => $size,
            'sha256' => $sha256,
            'original_name' => basename($file->getClientOriginalName()),
            'uuid' => $objectId,
            'visibility' => $visibility,
        ];
    }

    public function deleteStorageObject(string $storageKey, string $driver = 'remote', ?int $storageEndpointId = null): void
    {
        $endpoint = $this->endpoint($storageEndpointId);
        $path = '/media/'.rawurlencode($storageKey);
        $timestamp = (string) time();
        $signature = $this->bridgeSignature->sign($endpoint->secret, 'DELETE', $path, $timestamp, $storageKey, '', 0);
        $response = Http::timeout(15)
            ->withoutRedirecting()
            ->withHeaders([
                'X-Beta-Bos-Tenant' => (string) $this->context->id(),
                'X-Beta-Bos-Object' => $storageKey,
                'X-Beta-Bos-Timestamp' => $timestamp,
                'X-Beta-Bos-Signature' => $signature,
            ])
            ->delete($this->endpointUrl($endpoint).$path);

        $this->assertSuccessful($response);
    }

    public function response(MediaAsset $asset): HttpResponse
    {
        $endpoint = $this->endpoint($asset->storage_endpoint_id);
        $objectId = $asset->object_id ?: $asset->storage_key;
        $path = '/media/'.rawurlencode($objectId);
        $timestamp = (string) time();
        $signature = $this->bridgeSignature->sign(
            $endpoint->secret,
            'GET',
            $path,
            $timestamp,
            $objectId,
            $asset->sha256,
            (int) $asset->size,
        );
        $remote = Http::timeout(15)
            ->withoutRedirecting()
            ->withHeaders([
                'X-Beta-Bos-Tenant' => (string) $asset->tenant_id,
                'X-Beta-Bos-Object' => $objectId,
                'X-Beta-Bos-Timestamp' => $timestamp,
                'X-Beta-Bos-Signature' => $signature,
            ])
            ->get($this->endpointUrl($endpoint).$path);

        $this->assertSuccessful($remote);

        if (($remote->header('X-Beta-Bos-Sha256') ?: $asset->sha256) !== $asset->sha256) {
            throw new InvalidArgumentException('Remote media hash does not match metadata.');
        }

        return response($remote->body(), 200, [
            'Content-Type' => $asset->mime_type,
            'Content-Length' => (string) $asset->size,
        ]);
    }

    private function endpoint(?int $endpointId = null): TenantStorageEndpoint
    {
        if (! $this->context->hasTenant()) {
            throw new InvalidArgumentException('Tenant context is required for remote media.');
        }

        return TenantStorageEndpoint::query()
            ->where('tenant_id', $this->context->id())
            ->where('status', 'active')
            ->when($endpointId !== null, fn ($query) => $query->whereKey($endpointId))
            ->firstOrFail();
    }

    private function endpointUrl(TenantStorageEndpoint $endpoint): string
    {
        $url = rtrim($endpoint->endpoint_url, '/');
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);
        $isLocalHttp = config('app.env') === 'local'
            && config('media.allow_insecure_local_endpoint')
            && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost'], true);

        if ($scheme !== 'https' && ! $isLocalHttp) {
            throw new InvalidArgumentException('Remote media endpoint must use HTTPS.');
        }

        return $url;
    }

    private function assertSuccessful(Response $response): void
    {
        if (! $response->successful()) {
            throw new InvalidArgumentException('Remote media operation failed.');
        }
    }

    private function assertAllowedFile(UploadedFile $file): string
    {
        $mime = $file->getMimeType();

        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidArgumentException('Unsupported file type.');
        }

        if ($file->getSize() > (int) config('media.max_upload_bytes', 5_242_880)) {
            throw new InvalidArgumentException('File exceeds maximum allowed size.');
        }

        return $mime;
    }
}
