<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    public function test_panel_page_is_available(): void
    {
        $response = $this->get('/panel');

        $response->assertOk()
            ->assertSee('پنل مالک');
    }

    public function test_owner_can_login_via_session(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()
            ->assertJsonPath('user.email', $user->email);
    }

    public function test_owner_can_logout(): void
    {
        $user = User::factory()->create(['password' => Hash::make('secret')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret',
        ]);

        $this->post('/logout')->assertNoContent();
    }

    public function test_owner_can_create_product_via_api(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/products', [
            'name' => 'کفش ورزشی',
            'description' => 'تست',
            'status' => 'draft',
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'کفش ورزشی');
    }

    public function test_owner_can_create_category_via_api(): void
    {
        [$tenant, , , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);

        $this->tenantRequest('post', '/api/v1/store/categories', [
            'name' => 'کفش',
            'slug' => 'shoes',
        ], $token)->assertCreated()
            ->assertJsonPath('name', 'کفش');
    }

    public function test_owner_can_list_products_via_api(): void
    {
        [$tenant, $user, , $token] = $this->setUpTenantMember(MembershipRole::TenantOwner);
        $category = Category::factory()->for($tenant)->create();
        Product::factory()->for($tenant)->for($category)->create(['name' => 'محصول تست']);

        $this->tenantRequest('get', '/api/v1/store/products', token: $token)
            ->assertOk()
            ->assertJsonPath('products.0.name', 'محصول تست');
    }
}
