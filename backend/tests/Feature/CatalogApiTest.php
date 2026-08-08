<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_owner_can_create_and_list_category(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        $response = $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Shoes',
            'slug' => 'shoes',
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'Shoes')
            ->assertJsonPath('slug', 'shoes')
            ->assertJsonPath('status', 'active');

        $this->assertDatabaseHas('categories', [
            'tenant_id' => $tenant->id,
            'name' => 'Shoes',
            'slug' => 'shoes',
        ]);

        $this->tenantRequest('get', '/api/v1/store/categories', token: $token)
            ->assertOk()
            ->assertJsonPath('categories.0.name', 'Shoes');
    }

    public function test_content_editor_can_manage_categories(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::ContentEditor);

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Editor Category',
        ], $token)->assertCreated();

        $this->tenantRequest('get', '/api/v1/store/categories', token: $token)
            ->assertOk();
    }

    public function test_slug_must_be_unique_within_tenant(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();

        Category::factory()->for($tenant)->create(['slug' => 'unique-slug']);

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'Duplicate',
            'slug' => 'unique-slug',
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
    }

    public function test_owner_can_create_draft_product(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();

        $response = $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Draft Product',
            'category_id' => $category->id,
            'status' => ProductStatus::Draft->value,
        ], $token)->assertCreated()
            ->assertJsonPath('status', ProductStatus::Draft->value);

        $this->assertDatabaseHas('products', [
            'tenant_id' => $tenant->id,
            'name' => 'Draft Product',
            'status' => ProductStatus::Draft->value,
        ]);
    }

    public function test_product_cannot_be_active_without_publishable_variant(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'No Variant',
            'category_id' => $category->id,
            'status' => ProductStatus::Active->value,
        ], $token)->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_member_of_other_tenant_cannot_access_catalog(): void
    {
        [$tenantA] = $this->setUpTenantMember();
        $hostA = $this->tenantHost();

        [, , , $tokenB] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('get', '/api/v1/store/categories', token: $tokenB, host: $hostA)
            ->assertForbidden();

        $this->tenantRequest('get', '/api/v1/store/products', token: $tokenB, host: $hostA)
            ->assertForbidden();
    }

    public function test_order_operator_cannot_create_products(): void
    {
        [, , , $token] = $this->setUpTenantMember(MembershipRole::OrderOperator);

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'Forbidden',
        ], $token)->assertForbidden();
    }

    public function test_owner_can_update_category_and_creates_audit(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create(['name' => 'Old']);

        $this->tenantRequest('patch', '/api/v1/store/categories/'.$category->id, [
            'name' => 'New',
        ], $token)->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'category.updated',
            'subject_type' => Category::class,
            'subject_id' => $category->id,
        ]);

        $audit = AuditLog::withoutGlobalScopes()->where('event', 'category.updated')->first();
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString('storage_key', json_encode($audit->before_json));
        $this->assertStringNotContainsString('storage_key', json_encode($audit->after_json));
    }

    public function test_owner_can_update_product_and_creates_audit(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember();
        $category = Category::factory()->for($tenant)->create();
        $product = Product::factory()->for($tenant)->create(['category_id' => $category->id, 'name' => 'Old']);

        $this->tenantRequest('patch', '/api/v1/store/products/'.$product->id, [
            'name' => 'New',
        ], $token)->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $tenant->id,
            'event' => 'product.updated',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
        ]);
    }

    public function test_slug_is_independent_across_tenants(): void
    {
        [$tenantA, $userA, , $tokenA] = $this->setUpTenantMember();
        [$tenantB, $userB, , $tokenB] = $this->setUpTenantMember();

        $this->actingAs($userA, 'sanctum')
            ->tenantRequest('post', '/api/v1/store/categories', [
                'name' => 'A',
                'slug' => 'shared-slug',
            ], host: $tenantA->slug.'.beta-bos.test')->assertCreated();

        $this->actingAs($userB, 'sanctum')
            ->tenantRequest('post', '/api/v1/store/categories', [
                'name' => 'B',
                'slug' => 'shared-slug',
            ], host: $tenantB->slug.'.beta-bos.test')->assertCreated();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/categories')
            ->assertUnauthorized();
    }
}
