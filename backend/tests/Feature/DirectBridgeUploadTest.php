<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Domain;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantStorageEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class DirectBridgeUploadTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createTenantWithEndpoint(string $slug, string $secret = 'bridge-secret'): Tenant
    {
        $tenant = Tenant::factory()->create(['slug' => $slug]);
        Store::factory()->for($tenant)->create();

        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $host = $tenant->slug.'.'.$baseDomain;

        Domain::factory()->for($tenant)->active()->create([
            'host' => $host,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);

        $this->tenantHosts[$tenant->id] = $host;

        TenantStorageEndpoint::create([
            'tenant_id' => $tenant->id,
            'endpoint_url' => 'https://media.example.test/bridge',
            'provider' => 'php-bridge',
            'secret' => $secret,
            'status' => 'active',
        ]);

        return $tenant;
    }

    #[Test]
    public function owner_can_request_upload_intent(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-1');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product',
            'status' => 'draft',
        ]);

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/upload-intent', [
            'sha256' => str_repeat('a', 64),
            'size' => 1024,
            'mime_type' => 'image/jpeg',
            'visibility' => 'public',
        ], $token);

        $response->assertCreated()
            ->assertJsonStructure([
                'object_id',
                'upload_url',
                'headers' => [
                    'X-Beta-Bos-Tenant',
                    'X-Beta-Bos-Object',
                    'X-Beta-Bos-Timestamp',
                    'X-Beta-Bos-Signature',
                ],
                'max_bytes',
                'allowed_mimes',
                'expires_in',
                'visibility',
            ])
            ->assertJsonPath('visibility', 'public')
            ->assertJsonPath('allowed_mimes.0', 'image/jpeg');
    }

    #[Test]
    public function upload_intent_rejects_non_member(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-2');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-2',
            'status' => 'draft',
        ]);

        $otherTenant = Tenant::factory()->create(['slug' => 'direct-upload-other']);
        Store::factory()->for($otherTenant)->create();
        Domain::factory()->for($otherTenant)->active()->create([
            'host' => 'direct-upload-other.beta-bos.test',
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        [, , , $otherToken] = $this->setUpTenantMember(tenant: $otherTenant);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/upload-intent', [
            'sha256' => str_repeat('a', 64),
            'size' => 1024,
            'mime_type' => 'image/jpeg',
        ], $otherToken)->assertNotFound();
    }

    #[Test]
    public function finalize_creates_media_asset_with_valid_bridge_signature(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-3', 'test-secret');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-3',
            'status' => 'draft',
        ]);

        $objectId = 'test-object-12345';
        $sha256 = str_repeat('b', 64);
        $size = 2048;
        $mime = 'image/png';
        $version = 1;
        $signature = hash_hmac('sha256', implode("\n", [$tenant->id, $objectId, $sha256, (string) $size, $mime, (string) $version]), 'test-secret');

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/finalize', [
            'object_id' => $objectId,
            'sha256' => $sha256,
            'size' => $size,
            'mime_type' => $mime,
            'version' => $version,
            'signature' => $signature,
            'visibility' => 'public',
        ], $token);

        $response->assertCreated()
            ->assertJsonPath('mime_type', 'image/png')
            ->assertJsonPath('size', 2048)
            ->assertJsonPath('visibility', 'public');

        $this->assertDatabaseHas('media_assets', [
            'tenant_id' => $tenant->id,
            'object_id' => $objectId,
            'sha256' => $sha256,
            'mime_type' => $mime,
            'size' => $size,
            'storage_driver' => 'remote',
        ]);
    }

    #[Test]
    public function finalize_rejects_invalid_bridge_signature(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-4', 'test-secret');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-4',
            'status' => 'draft',
        ]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/finalize', [
            'object_id' => 'test-object-12345',
            'sha256' => str_repeat('b', 64),
            'size' => 2048,
            'mime_type' => 'image/png',
            'version' => 1,
            'signature' => 'invalid-signature',
            'visibility' => 'public',
        ], $token)->assertStatus(422);
    }

    #[Test]
    public function finalize_rejects_hash_mismatch(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-5', 'test-secret');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-5',
            'status' => 'draft',
        ]);

        $objectId = 'test-object-12345';
        $sha256 = str_repeat('b', 64);
        $size = 2048;
        $mime = 'image/png';
        $version = 1;
        $signature = hash_hmac('sha256', implode("\n", [$tenant->id, $objectId, $sha256, (string) $size, $mime, (string) $version]), 'test-secret');

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/finalize', [
            'object_id' => $objectId,
            'sha256' => str_repeat('c', 64),
            'size' => $size,
            'mime_type' => $mime,
            'version' => $version,
            'signature' => $signature,
            'visibility' => 'public',
        ], $token)->assertStatus(422);
    }

    #[Test]
    public function finalize_rejects_mime_mismatch(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-6', 'test-secret');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-6',
            'status' => 'draft',
        ]);

        $objectId = 'test-object-12345';
        $sha256 = str_repeat('b', 64);
        $size = 2048;
        $mime = 'image/jpeg';
        $version = 1;
        $signature = hash_hmac('sha256', implode("\n", [$tenant->id, $objectId, $sha256, (string) $size, $mime, (string) $version]), 'test-secret');

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/finalize', [
            'object_id' => $objectId,
            'sha256' => $sha256,
            'size' => $size,
            'mime_type' => 'image/png',
            'version' => $version,
            'signature' => $signature,
            'visibility' => 'public',
        ], $token)->assertStatus(422);
    }

    #[Test]
    public function finalize_respects_tenant_isolation(): void
    {
        $tenantA = $this->createTenantWithEndpoint('direct-upload-7a', 'secret-a');
        [$tenantA, , , $tokenA] = $this->setUpTenantMember(tenant: $tenantA);
        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->for($categoryA)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-7a',
            'status' => 'draft',
        ]);

        $tenantB = $this->createTenantWithEndpoint('direct-upload-7b', 'secret-b');
        [$tenantB, , , $tokenB] = $this->setUpTenantMember(tenant: $tenantB);

        $this->tenantRequest('post', '/api/v1/store/products/'.$productA->id.'/media/finalize', [
            'object_id' => 'test-object-12345',
            'sha256' => str_repeat('b', 64),
            'size' => 2048,
            'mime_type' => 'image/png',
            'version' => 1,
            'signature' => 'some-signature',
            'visibility' => 'public',
        ], $tokenB)->assertNotFound();
    }

    #[Test]
    public function upload_intent_requires_active_storage_endpoint(): void
    {
        $tenant = Tenant::factory()->create(['slug' => 'direct-upload-8']);
        Store::factory()->for($tenant)->create();
        $baseDomain = rtrim(config('tenancy.base_domain', 'beta-bos.test'), '.');
        $host = $tenant->slug.'.'.$baseDomain;
        $this->tenantHosts[$tenant->id] = $host;
        Domain::factory()->for($tenant)->active()->create([
            'host' => $host,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-8',
            'status' => 'draft',
        ]);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/upload-intent', [
            'sha256' => str_repeat('a', 64),
            'size' => 1024,
            'mime_type' => 'image/jpeg',
        ], $token)->assertNotFound();
    }

    #[Test]
    public function finalize_does_not_create_orphan_media_on_invalid_signature(): void
    {
        $tenant = $this->createTenantWithEndpoint('direct-upload-9', 'test-secret');
        [$tenant, , , $token] = $this->setUpTenantMember(tenant: $tenant);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Test Product',
            'slug' => 'test-product-9',
            'status' => 'draft',
        ]);

        $initialCount = MediaAsset::query()->count();

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media/finalize', [
            'object_id' => 'test-object-12345',
            'sha256' => str_repeat('b', 64),
            'size' => 2048,
            'mime_type' => 'image/png',
            'version' => 1,
            'signature' => 'invalid-signature',
            'visibility' => 'public',
        ], $token)->assertStatus(422);

        $this->assertSame($initialCount, MediaAsset::query()->count());
    }
}
