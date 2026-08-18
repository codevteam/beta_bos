<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-ORD'): array
    {
        [$tenant, , , $ownerToken] = $this->setUpTenantMember();

        $category = Category::factory()->for($tenant)->create([
            'name' => 'Shoes',
            'slug' => 'shoes',
        ]);

        $product = Product::factory()->for($tenant)->for($category)->create([
            'name' => 'Running Shoe',
            'status' => ProductStatus::Active,
        ]);

        $variant = ProductVariant::factory()->for($product)->create([
            'sku' => $sku,
            'name' => 'Size 42',
            'price' => $price,
            'stock_quantity' => $stock,
            'status' => 'active',
        ]);

        return [$tenant, $variant, $ownerToken];
    }

    private function validCheckoutPayload(int $variantId, int $quantity = 1): array
    {
        return [
            'items' => [['variant_id' => $variantId, 'quantity' => $quantity]],
            'customer_name' => 'علی احمدی',
            'customer_email' => 'ali@example.test',
            'shipping_address' => [
                'line1' => 'خیابان ولیعصر ۱۰',
                'city' => 'تهران',
                'postal_code' => '1234564567',
                'country' => 'IR',
            ],
        ];
    }

    private function createCustomer(Tenant $tenant): User
    {
        $customer = User::factory()->create();
        TenantMembership::create([
            'tenant_id' => $tenant->id,
            'user_id' => $customer->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        return $customer;
    }

    private function placeCheckout(Tenant $tenant, int $variantId, int $quantity = 1, string $key = 'order-key-001'): TestResponse
    {
        $customer = $this->createCustomer($tenant);

        return $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', $this->validCheckoutPayload($variantId, $quantity), null, $this->tenantHosts[$tenant->id], [
            'Idempotency-Key' => $key,
        ])->assertCreated();
    }

    private function callCallback(string $url, string $payload, string $signature, ?string $apiKey = null): TestResponse
    {
        return $this->call('POST', $url, [], [], [], [
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_X_STORE_API_KEY' => $apiKey ?? '',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_owner_can_list_orders_of_own_tenant(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock();
        $checkout = $this->placeCheckout($tenant, $variant->id, 2);

        $this->tenantRequest('get', '/api/v1/store/orders', token: $ownerToken)
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $checkout->json('order.id'))
            ->assertJsonPath('orders.0.customer_name', 'علی احمدی')
            ->assertJsonPath('orders.0.status', OrderStatus::PendingPayment->value)
            ->assertJsonPath('orders.0.total_amount', 1_250_000 * 2 + 20000);
    }

    public function test_order_list_is_scoped_to_tenant(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(sku: 'SKU-A');
        $this->placeCheckout($tenantA, $variantA->id, 1, 'order-a');

        [$tenantB, , , $tokenB] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/orders', token: $tokenB)
            ->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    public function test_order_operator_can_list_orders_but_content_editor_cannot(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $this->placeCheckout($tenant, $variant->id, 1);

        [, , , $operatorToken] = $this->setUpTenantMember(role: MembershipRole::OrderOperator, tenant: $tenant);
        $this->tenantRequest('get', '/api/v1/store/orders', token: $operatorToken)
            ->assertOk()
            ->assertJsonCount(1, 'orders');

        [, , , $editorToken] = $this->setUpTenantMember(role: MembershipRole::ContentEditor, tenant: $tenant);
        $this->tenantRequest('get', '/api/v1/store/orders', token: $editorToken)
            ->assertStatus(403);
    }

    public function test_owner_can_view_order_detail(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock();
        $checkout = $this->placeCheckout($tenant, $variant->id, 2);

        $this->tenantRequest('get', '/api/v1/store/orders/'.$checkout->json('order.id'), token: $ownerToken)
            ->assertOk()
            ->assertJsonPath('order.id', $checkout->json('order.id'))
            ->assertJsonPath('order.items.0.sku', 'SKU-ORD')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.payment.status', PaymentStatus::Pending->value);
    }

    public function test_order_detail_of_other_tenant_returns_404(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(sku: 'SKU-A');
        $checkout = $this->placeCheckout($tenantA, $variantA->id, 1, 'order-cross');

        [$tenantB, , , $tokenB] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/orders/'.$checkout->json('order.id'), token: $tokenB)
            ->assertNotFound();
    }

    public function test_owner_can_cancel_pending_order_and_stock_is_released(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock(stock: 10);
        $checkout = $this->placeCheckout($tenant, $variant->id, 3);

        $variant->refresh();
        $this->assertEquals(7, $variant->stock_quantity);

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout->json('order.id').'/cancel', token: $ownerToken)
            ->assertOk()
            ->assertJsonPath('order.status', OrderStatus::Cancelled->value)
            ->assertJsonPath('order.cancelled_at', fn ($v) => $v !== null);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Cancelled->value,
        ]);

        $variant->refresh();
        $this->assertEquals(10, $variant->stock_quantity);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Failed->value,
        ]);
    }

    public function test_cancel_creates_audit_log_without_sensitive_data(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock();
        $checkout = $this->placeCheckout($tenant, $variant->id, 1);

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout->json('order.id').'/cancel', token: $ownerToken)
            ->assertOk();

        $audit = AuditLog::withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('subject_type', Order::class)
            ->where('subject_id', $checkout->json('order.id'))
            ->orderByDesc('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('order.cancelled', $audit->event);
        $this->assertSame('pending_payment', $audit->before_json['status'] ?? null);
        $this->assertSame('cancelled', $audit->after_json['status'] ?? null);
        $this->assertArrayNotHasKey('customer_email', $audit->after_json);
        $this->assertArrayNotHasKey('shipping_address', $audit->after_json);
    }

    public function test_paid_order_cannot_be_cancelled(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock(stock: 5);
        $checkout = $this->placeCheckout($tenant, $variant->id, 1, 'order-paid');
        $host = $this->tenantHosts[$tenant->id];

        $this->callCallback(
            $checkout->json('payment.callback_url'),
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        )->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout->json('order.id').'/cancel', token: $ownerToken)
            ->assertStatus(422);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $variant->refresh();
        $this->assertEquals(4, $variant->stock_quantity);
    }

    public function test_cancel_of_other_tenant_order_returns_404(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(sku: 'SKU-A');
        $checkout = $this->placeCheckout($tenantA, $variantA->id, 1, 'order-cross-cancel');

        [$tenantB, , , $tokenB] = $this->setUpTenantMember();

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout->json('order.id').'/cancel', token: $tokenB)
            ->assertNotFound();
    }

    public function test_expired_pending_orders_are_cancelled_and_stock_released(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock(stock: 8);
        $checkout = $this->placeCheckout($tenant, $variant->id, 2, 'order-expire');

        Order::withoutGlobalScopes()
            ->whereKey($checkout->json('order.id'))
            ->update(['updated_at' => now()->subMinutes(120)]);

        $variant->refresh();
        $this->assertEquals(6, $variant->stock_quantity);

        $expired = app(OrderService::class)->expirePending(olderThanMinutes: 60);

        $this->assertSame(1, $expired);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Cancelled->value,
        ]);

        $variant->refresh();
        $this->assertEquals(8, $variant->stock_quantity);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Failed->value,
        ]);
    }

    public function test_fresh_pending_order_is_not_expired(): void
    {
        [$tenant, $variant, $ownerToken] = $this->createProductWithStock(stock: 8);
        $checkout = $this->placeCheckout($tenant, $variant->id, 1, 'order-fresh');

        $expired = app(OrderService::class)->expirePending(olderThanMinutes: 60);

        $this->assertSame(0, $expired);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        $variant->refresh();
        $this->assertEquals(7, $variant->stock_quantity);
    }

    public function test_unauthenticated_user_cannot_access_orders(): void
    {
        [$tenant] = $this->setUpTenantMember();

        $this->tenantRequest('get', '/api/v1/store/orders', host: $this->tenantHosts[$tenant->id])
            ->assertStatus(401);
    }
}
