<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class ProductMediaApiTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_upload_and_list_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('photo.jpg', 800, 600, 90);

        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
            'visibility' => 'public',
        ], $token)->assertCreated()
            ->assertJsonPath('original_name', 'photo.jpg')
            ->assertJsonPath('mime_type', 'image/jpeg')
            ->assertJsonPath('visibility', 'public');

        $this->assertDatabaseHas('media_assets', [
            'tenant_id' => $tenant->id,
            'collection' => 'product',
            'original_name' => 'photo.jpg',
            'visibility' => 'public',
        ]);

        $this->tenantRequest('get', '/api/v1/store/products/'.$product->id.'/media', token: $token)
            ->assertOk()
            ->assertJsonPath('media.0.original_name', 'photo.jpg')
            ->assertJsonPath('media.0.sort_order', 1);
    }

    public function test_upload_rejects_invalid_mime_type(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->create('doc.pdf', 100);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_upload_rejects_file_exceeding_max_size(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('large.jpg', 4000, 3000)->size(6 * 1024 * 1024);

        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('file');
    }

    public function test_content_editor_can_manage_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::ContentEditor);
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('editor.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertCreated();
    }

    public function test_response_never_exposes_storage_key(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('secret.jpg');
        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token)->assertCreated();

        $this->assertArrayNotHasKey('storage_key', $response->json());
    }

    public function test_reorder_requires_all_media_ids(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file1 = UploadedFile::fake()->image('a.jpg');
        $file2 = UploadedFile::fake()->image('b.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file1], $token);
        $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file2], $token);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/media/reorder', [
            'media_asset_ids' => [1],
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('media_asset_ids');
    }

    public function test_reorder_changes_sort_order(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file1 = UploadedFile::fake()->image('a.jpg');
        $file2 = UploadedFile::fake()->image('b.jpg');
        $r1 = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file1], $token);
        $r2 = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file2], $token);

        $id1 = $r1->json('id');
        $id2 = $r2->json('id');

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/media/reorder', [
            'media_asset_ids' => [$id2, $id1],
        ], $token)->assertOk();

        $context = app(TenantContext::class);
        $context->set($tenant);
        $media = $product->mediaAssets()->orderBy('product_media.sort_order')->get();
        $context->clear();

        $this->assertCount(2, $media);
        $this->assertSame($id2, $media->first()->id);
        $this->assertSame($id1, $media->last()->id);
    }

    public function test_detach_removes_media_from_product(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('detach.jpg');
        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', [
            'file' => $file,
        ], $token);
        $mediaId = $response->json('id');

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/media/'.$mediaId, token: $token)
            ->assertOk()
            ->assertJsonPath('status', 'detached');

        $this->tenantRequest('get', '/api/v1/store/products/'.$product->id.'/media', token: $token)
            ->assertOk()
            ->assertJsonCount(0, 'media');
    }

    public function test_detach_media_of_other_tenant_returns_403(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        $categoryB = Category::factory()->create(['tenant_id' => $tenantA->id + 1]);
        $productB = Product::factory()->create(['tenant_id' => $tenantA->id + 1, 'category_id' => $categoryB->id]);

        $file = UploadedFile::fake()->image('other.jpg');
        $r = $this->tenantRequest('post', '/api/v1/store/products/'.$productB->id.'/media', ['file' => $file], $tokenB);
        $mediaIdB = $r->json('id');

        $this->tenantRequest('delete', '/api/v1/store/products/'.$productB->id.'/media/'.$mediaIdB, token: $tokenB, host: $hostA)
            ->assertForbidden();
    }

    public function test_reorder_with_duplicate_media_id_returns_422(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file1 = UploadedFile::fake()->image('a.jpg');
        $file2 = UploadedFile::fake()->image('b.jpg');
        $r1 = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file1], $token);
        $r2 = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file2], $token);
        $id1 = $r1->json('id');
        $id2 = $r2->json('id');

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id.'/media/reorder', [
            'media_asset_ids' => [$id1, $id2, $id1],
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('media_asset_ids');
    }

    public function test_reorder_with_other_product_media_returns_404(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $productA = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $productB = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $fileA = UploadedFile::fake()->image('a.jpg');
        $fileB = UploadedFile::fake()->image('b.jpg');
        $idA = $this->tenantRequest('post', '/api/v1/store/products/'.$productA->id.'/media', ['file' => $fileA], $token)->json('id');
        $idB = $this->tenantRequest('post', '/api/v1/store/products/'.$productB->id.'/media', ['file' => $fileB], $token)->json('id');

        $this->tenantRequest('patch', '/api/v1/store/products/'.$productA->id.'/media/reorder', [
            'media_asset_ids' => [$idA, $idB],
        ], $token)->assertNotFound();
    }

    public function test_detach_other_product_media_returns_404(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $productA = Product::factory()->for($tenant)->create(['category_id' => $category->id]);
        $productB = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('b.jpg');
        $idB = $this->tenantRequest('post', '/api/v1/store/products/'.$productB->id.'/media', ['file' => $file], $token)->json('id');

        $this->tenantRequest('delete', '/api/v1/store/products/'.$productA->id.'/media/'.$idB, token: $token)
            ->assertNotFound();
    }

    public function test_detach_creates_audit_event(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('audit.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file], $token)->json('id');

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/media/'.$mediaId, token: $token)
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'product_media.detached',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
        ]);
    }

    public function test_unauthenticated_media_upload_is_rejected(): void
    {
        $this->setUpTenantMember();

        $file = UploadedFile::fake()->image('unauth.jpg');
        $this->tenantRequest('post', '/api/v1/store/products/1/media', ['file' => $file])
            ->assertUnauthorized();
    }

    public function test_public_media_delivery_returns_stream(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id, 'status' => ProductStatus::Active]);

        $file = UploadedFile::fake()->image('public.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'public'], $token)->json('id');

        $this->tenantRequest('get', '/api/v1/media/'.$mediaId, token: null, host: $tenant->slug.'.beta-bos.test')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_public_media_delivery_rejects_private_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id, 'status' => ProductStatus::Active]);

        $file = UploadedFile::fake()->image('private.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'private'], $token)->json('id');

        $this->tenantRequest('get', '/api/v1/media/'.$mediaId, token: null, host: $tenant->slug.'.beta-bos.test')
            ->assertNotFound();
    }

    public function test_public_media_delivery_rejects_unattached_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id, 'status' => ProductStatus::Active]);

        $file = UploadedFile::fake()->image('unattached.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'public'], $token)->json('id');

        $this->tenantRequest('delete', '/api/v1/store/products/'.$product->id.'/media/'.$mediaId, token: $token)->assertOk();

        $this->tenantRequest('get', '/api/v1/media/'.$mediaId, token: null, host: $tenant->slug.'.beta-bos.test')
            ->assertNotFound();
    }

    public function test_public_media_delivery_rejects_cross_tenant_media(): void
    {
        [$tenantA, $userA, , $tokenA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB] = $this->setUpTenantMember();

        $categoryA = Category::factory()->for($tenantA)->create();
        $productA = Product::factory()->for($tenantA)->create(['category_id' => $categoryA->id, 'status' => ProductStatus::Active]);

        $file = UploadedFile::fake()->image('cross.jpg');
        $mediaId = $this->actingAs($userA, 'sanctum')
            ->tenantRequest('post', '/api/v1/store/products/'.$productA->id.'/media', ['file' => $file, 'visibility' => 'public'], host: $tenantA->slug.'.beta-bos.test')->json('id');

        $this->tenantRequest('get', '/api/v1/media/'.$mediaId, token: null, host: $tenantB->slug.'.beta-bos.test')
            ->assertNotFound();
    }

    public function test_signed_url_generates_valid_download_link(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('private.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'private'], $token)->json('id');

        $response = $this->tenantRequest('post', '/api/v1/store/media/'.$mediaId.'/signed-url', token: $token)
            ->assertOk()
            ->assertJsonStructure(['url', 'expires']);

        $this->assertStringContainsString('/api/v1/media/'.$mediaId.'/download', $response->json('url'));
        $this->assertStringContainsString('expires=', $response->json('url'));
        $this->assertStringContainsString('sig=', $response->json('url'));
    }

    public function test_signed_url_download_streams_private_media(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('private.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'private'], $token)->json('id');

        $signedUrl = $this->tenantRequest('post', '/api/v1/store/media/'.$mediaId.'/signed-url', token: $token)->json('url');

        $this->setUpGatewayForTenant($tenant);
        $this->gatewayRequest('get', $signedUrl, $tenant)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_signed_url_rejects_expired_token(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('private.jpg');
        $mediaId = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'private'], $token)->json('id');

        $expired = now()->subMinutes(31)->timestamp;
        $sig = hash_hmac('sha256', $mediaId.'|'.$expired, config('app.key'));
        $url = '/api/v1/media/'.$mediaId.'/download?expires='.$expired.'&sig='.$sig;

        $this->tenantRequest('get', $url, token: null, host: $tenant->slug.'.beta-bos.test')->assertForbidden();
    }

    public function test_public_media_response_contains_preview_url(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('preview.jpg');
        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'public'], $token);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'uuid',
                'original_name',
                'mime_type',
                'size',
                'visibility',
                'status',
                'sort_order',
                'preview_url',
            ])
            ->assertJsonPath('preview_url', url('/api/v1/media/'.$response->json('id')));
    }

    public function test_private_media_response_has_null_preview_url(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id]);

        $file = UploadedFile::fake()->image('private-preview.jpg');
        $response = $this->tenantRequest('post', '/api/v1/store/products/'.$product->id.'/media', ['file' => $file, 'visibility' => 'private'], $token);

        $response->assertCreated()
            ->assertJsonPath('preview_url', null);
    }
}
