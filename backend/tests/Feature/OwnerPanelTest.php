<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_dashboard_page_is_available(): void
    {
        $response = $this->get('/owner/dashboard');

        $response->assertOk()
            ->assertSee('Owner Panel')
            ->assertSee('محصولات');
    }

    public function test_landing_page_is_visible_from_site_root(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('پنل مالک')
            ->assertSee('داشبورد');
    }

    public function test_owner_products_page_can_add_a_product(): void
    {
        $this->withSession([])
            ->post('/owner/products', [
                'name' => 'کفش ورزشی',
                'price' => '1750000',
                'status' => 'draft',
            ])->assertRedirect('/owner/products');

        $this->get('/owner/products')
            ->assertOk()
            ->assertSee('کفش ورزشی')
            ->assertSee('1,750,000');
    }
}
