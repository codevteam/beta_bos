<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\MediaAsset;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use App\Services\MediaStorageService;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Mockery;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CatalogAtomicityTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_audit_failure_rolls_back_category_mutation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Atomic Category',
        ], $token)->assertStatus(500);

        $this->assertDatabaseMissing('categories', [
            'tenant_id' => $tenant->id,
            'name' => 'Atomic Category',
        ]);

        $this->assertDatabaseMissing('audit_logs', [
            'event' => 'category.created',
        ]);
    }

    public function test_audit_failure_rolls_back_product_mutation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Atomic Product',
            'category_id' => $category->id,
        ], $token)->assertStatus(500);

        $this->assertDatabaseMissing('products', [
            'tenant_id' => $tenant->id,
            'name' => 'Atomic Product',
        ]);
    }

    public function test_audit_failure_rolls_back_variant_mutation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/variants', [
            'sku' => 'FAIL-SKU',
            'price' => 1000,
        ], $token)->assertStatus(500);

        $this->assertDatabaseMissing('product_variants', [
            'sku' => 'FAIL-SKU',
        ]);
    }

    public function test_audit_failure_rolls_back_media_attachment(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $file = UploadedFile::fake()->image('atomic.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertStatus(500);

        $this->assertDatabaseMissing('media_assets', [
            'original_name' => 'atomic.jpg',
        ]);
        $this->assertDatabaseMissing('product_media', [
            'product_id' => $product->id,
        ]);
    }

    public function test_storage_failure_prevents_db_mutation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $mediaMock = Mockery::mock(MediaStorageService::class);
        $mediaMock->shouldReceive('prepareUpload')->andThrow(new InvalidArgumentException('storage failed'));
        app()->instance(MediaStorageService::class, $mediaMock);

        $file = UploadedFile::fake()->image('fail.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseMissing('media_assets', [
            'original_name' => 'fail.jpg',
        ]);
        $this->assertDatabaseMissing('product_media', [
            'product_id' => $product->id,
        ]);
    }

    public function test_db_failure_after_storage_write_triggers_compensation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        Storage::fake('local');

        $mediaStorage = new class(app(TenantContext::class)) extends MediaStorageService
        {
            public ?string $preparedStorageKey = null;

            public function prepareUpload(UploadedFile $file, string $visibility = 'public'): array
            {
                $metadata = parent::prepareUpload($file, $visibility);
                $this->preparedStorageKey = $metadata['storage_key'];

                return $metadata;
            }
        };
        app()->instance(MediaStorageService::class, $mediaStorage);

        $unrelatedStorageKey = 'unrelated/sentinel.txt';
        Storage::disk('local')->put($unrelatedStorageKey, 'keep me');

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $file = UploadedFile::fake()->image('compensate.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertStatus(500);

        $this->assertDatabaseMissing('media_assets', [
            'original_name' => 'compensate.jpg',
        ]);
        $this->assertDatabaseMissing('product_media', [
            'product_id' => $product->id,
        ]);
        $this->assertNotNull($mediaStorage->preparedStorageKey);
        Storage::disk('local')->assertMissing($mediaStorage->preparedStorageKey);
        Storage::disk('local')->assertExists($unrelatedStorageKey);
    }

    public function test_storage_put_false_prevents_db_mutation(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $disk = Mockery::mock();
        $disk->shouldReceive('put')->once()->andReturnFalse();
        Storage::shouldReceive('disk')->once()->with('local')->andReturn($disk);

        $file = UploadedFile::fake()->image('putfalse.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseMissing('media_assets', [
            'original_name' => 'putfalse.jpg',
        ]);
        $this->assertDatabaseMissing('product_media', [
            'product_id' => $product->id,
        ]);
    }

    public function test_audit_failure_rolls_back_category_update(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create(['name' => 'Old']);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('patch', '/api/v1/store/categories/'.$category->id, [
            'name' => 'New',
        ], $token)->assertStatus(500);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Old',
        ]);
    }

    public function test_audit_failure_rolls_back_product_update(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id, 'name' => 'Old']);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id, [
            'name' => 'New',
        ], $token)->assertStatus(500);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Old',
        ]);
    }

    public function test_audit_failure_rolls_back_variant_update(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $variant = ProductVariant::factory()->for($product)->create(['name' => 'Old']);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/variants/'.$variant->id, [
            'name' => 'New',
        ], $token)->assertStatus(500);

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'name' => 'Old',
        ]);
    }

    public function test_audit_failure_rolls_back_media_detach(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $file = UploadedFile::fake()->image('detach.jpg');
        $media = MediaAsset::factory()->for($tenant)->create();
        $product->mediaAssets()->attach($media->id, ['tenant_id' => $tenant->id, 'sort_order' => 0]);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/media/'.$media->id, token: $token)
            ->assertStatus(500);

        $this->assertDatabaseHas('product_media', [
            'product_id' => $product->id,
            'media_asset_id' => $media->id,
        ]);
    }

    public function test_audit_failure_rolls_back_media_reorder(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $file1 = UploadedFile::fake()->image('reorder1.jpg');
        $file2 = UploadedFile::fake()->image('reorder2.jpg');
        $media1 = MediaAsset::factory()->for($tenant)->create();
        $media2 = MediaAsset::factory()->for($tenant)->create();
        $product->mediaAssets()->attach($media1->id, ['tenant_id' => $tenant->id, 'sort_order' => 0]);
        $product->mediaAssets()->attach($media2->id, ['tenant_id' => $tenant->id, 'sort_order' => 1]);

        $auditMock = Mockery::mock(AuditLogger::class);
        $auditMock->shouldReceive('log')->andThrow(new \RuntimeException('audit failed'));
        app()->instance(AuditLogger::class, $auditMock);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/media/reorder', [
            'media_asset_ids' => [$media2->id, $media1->id],
        ], $token)->assertStatus(500);

        $this->assertDatabaseHas('product_media', [
            'product_id' => $product->id,
            'media_asset_id' => $media1->id,
            'sort_order' => 0,
        ]);
        $this->assertDatabaseHas('product_media', [
            'product_id' => $product->id,
            'media_asset_id' => $media2->id,
            'sort_order' => 1,
        ]);
    }
}
