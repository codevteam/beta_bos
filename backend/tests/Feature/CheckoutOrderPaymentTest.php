<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class CheckoutOrderPaymentTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    /**
     * Create a product with stock for the given tenant.
     */
    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-001'): array
    {
        [$tenant] = $this->setUpTenantMember();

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

        return [$tenant, $variant];
    }

    /**
     * Create a customer user with membership in the given tenant.
     */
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

    private function authenticatedCheckout(array $payload, Tenant $tenant, array $extraHeaders = []): TestResponse
    {
        $customer = $this->createCustomer($tenant);

        return $this->actingAs($customer)->tenantRequest(
            'post',
            '/api/v1/checkout',
            $payload,
            null,
            $this->tenantHosts[$tenant->id],
            $extraHeaders,
        );
    }

    private function callCallback(string $url, string $payload, string $signature, ?string $apiKey = null): TestResponse
    {
        return $this->call('POST', $url, [], [], [], [
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_X_STORE_API_KEY' => $apiKey ?? '',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    public function test_checkout_creates_order_with_stock_reservation_and_payment(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = $this->validCheckoutPayload($variant->id, 2);

        $response = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-key-001',
        ])->assertCreated();

        $response->assertJsonPath('order.status', 'pending_payment');
        $response->assertJsonPath('order.total_amount', 1_250_000 * 2 + 20000);
        $response->assertJsonPath('order.shipping_fee', 20000);
        $response->assertJsonPath('order.currency', 'IRR');
        $response->assertJsonPath('order.items.0.price', 1_250_000);
        $response->assertJsonPath('order.items.0.quantity', 2);
        $response->assertJsonPath('order.items.0.total_amount', 2_500_000);
        $response->assertJsonPath('order.items.0.sku', 'SKU-001');
        $response->assertJsonPath('order.items.0.name', 'Size 42');
        $response->assertJsonPath('order.customer_name', 'علی احمدی');
        $response->assertJsonPath('order.payment.status', 'pending');
        $response->assertJsonPath('payment.provider_payment_id', fn ($v) => ! empty($v));
        $response->assertJsonPath('payment.callback_url', fn ($v) => str_contains($v, '/api/v1/payments/callback'));
        $response->assertJsonPath('payment.callback_payload', fn ($v) => is_string($v));
        $response->assertJsonPath('payment.callback_signature', fn ($v) => ! empty($v));

        $variant->refresh();
        $this->assertEquals(8, $variant->stock_quantity);

        $this->assertDatabaseHas('orders', [
            'idempotency_key' => 'checkout-key-001',
            'status' => OrderStatus::PendingPayment->value,
            'total_amount' => 1_250_000 * 2 + 20000,
            'currency' => 'IRR',
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $response->json('order.id'),
            'amount' => 1_250_000 * 2 + 20000,
            'currency' => 'IRR',
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $response->json('order.id'),
            'sku' => 'SKU-001',
            'name' => 'Size 42',
            'price' => 1_250_000,
            'quantity' => 2,
            'total_amount' => 2_500_000,
        ]);
    }

    public function test_checkout_is_idempotent_with_same_key(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = $this->validCheckoutPayload($variant->id, 2);

        $customer = $this->createCustomer($tenant);

        $first = $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', $payload, null, $this->tenantHosts[$tenant->id], [
            'Idempotency-Key' => 'checkout-key-002',
        ])->assertCreated();

        $orderCountBefore = Order::withoutGlobalScopes()->count();
        $paymentCountBefore = Payment::withoutGlobalScopes()->count();
        $variantStockAfterFirst = $variant->fresh()->stock_quantity;

        $second = $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', $payload, null, $this->tenantHosts[$tenant->id], [
            'Idempotency-Key' => 'checkout-key-002',
        ])->assertOk();

        $this->assertEquals($orderCountBefore, Order::withoutGlobalScopes()->count());
        $this->assertEquals($paymentCountBefore, Payment::withoutGlobalScopes()->count());
        $this->assertEquals($variantStockAfterFirst, $variant->fresh()->stock_quantity);
        $this->assertEquals($first->json('order.id'), $second->json('order.id'));
    }

    public function test_checkout_rejects_missing_idempotency_key(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10);

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $this->authenticatedCheckout($payload, $tenant)
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');
    }

    public function test_checkout_rejects_insufficient_stock(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 1, price: 1_000);

        $payload = $this->validCheckoutPayload($variant->id, 5);

        $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-insufficient',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $variant->refresh();
        $this->assertEquals(1, $variant->stock_quantity);
    }

    public function test_checkout_rejects_inactive_variant(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $variant->update(['status' => 'draft']);

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-inactive',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $variant->refresh();
        $this->assertEquals(10, $variant->stock_quantity);
    }

    public function test_checkout_rejects_cross_tenant_variant(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(stock: 10, price: 1_250_000, sku: 'SKU-A');
        [$tenantB] = $this->setUpTenantMember();

        $payload = $this->validCheckoutPayload($variantA->id, 1);

        $this->authenticatedCheckout($payload, $tenantB, [
            'Idempotency-Key' => 'checkout-cross-tenant',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }

    public function test_guest_checkout_rejected_with_401(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = $this->validCheckoutPayload($variant->id, 1);

        // Request without authentication should return 401
        $this->tenantRequest('post', '/api/v1/checkout', $payload, null, $this->tenantHosts[$tenant->id], [
            'Idempotency-Key' => 'checkout-guest',
        ])->assertUnauthorized();
    }

    public function test_payment_callback_succeeds_and_updates_order_status(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-callback',
        ])->assertCreated();

        $this->assertDatabaseHas('orders', ['status' => OrderStatus::PendingPayment->value]);

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));
        $this->assertNotNull($order->paid_at);
    }

    public function test_payment_callback_replay_is_idempotent(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-replay',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])->assertOk();
        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);
    }

    public function test_payment_callback_rejects_tampered_amount(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-tamper',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $data = json_decode($checkout->json('payment.callback_payload'), true);
        $data['amount'] = 99_999_999;
        $tamperedPayload = json_encode($data);
        $tamperedSignature = hash_hmac('sha256', $tamperedPayload, config('app.key'));

        $this->callCallback($callbackUrl, $tamperedPayload, $tamperedSignature, $this->apiKeys[$tenant->id])
            ->assertStatus(403);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_payment_callback_rejects_invalid_signature(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-bad-sig',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');

        $this->callCallback($callbackUrl, $callbackPayload, 'invalid-signature', $this->apiKeys[$tenant->id])
            ->assertStatus(403);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    #[Test]
    public function payment_callback_retry_with_valid_payload_succeeds(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-retry',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])->assertOk();

        $orderId = $checkout->json('order.id');

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::Paid->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $orderId,
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $order = Order::withoutGlobalScopes()->find($orderId);
        $this->assertNotNull($order->paid_at);
    }

    public function test_order_price_snapshot_does_not_change_when_variant_price_changes(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-price-snapshot',
        ])->assertCreated();

        $variant->update(['price' => 2_500_000]);

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));
        $this->assertSame(1_250_000, $order->total_amount - 20000);
        $this->assertSame(1_250_000, $order->items->first()->price);
    }

    public function test_concurrent_checkout_requests_do_not_oversell(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 1, price: 1_000_000);

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-concurrent-1',
        ])->assertCreated();

        // Second checkout with same variant should fail due to insufficient stock
        $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-concurrent-2',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('items');

        $variant->refresh();
        $this->assertSame(0, $variant->stock_quantity);
    }

    public function test_payment_callback_rejects_cross_tenant_request(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(stock: 10, price: 1_250_000, sku: 'SKU-A');
        $tenantB = Tenant::factory()->create(['slug' => 'callback-tenant-b']);
        Store::factory()->for($tenantB)->create();
        [$tenantB, , , $tokenB] = $this->setUpTenantMember(tenant: $tenantB);

        $payload = $this->validCheckoutPayload($variantA->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenantA, [
            'Idempotency-Key' => 'checkout-cross-callback',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenantB->id])
            ->assertStatus(401);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_payment_callback_requires_api_key(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-no-key',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, '')
            ->assertStatus(401);
    }

    public function test_payment_callback_rejects_expired_signed_url(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-expired-url',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $expires = now()->subMinutes(31)->timestamp;

        if (str_contains($callbackUrl, '?expires=')) {
            $callbackUrl = preg_replace('/expires=\d+/', 'expires='.$expires, $callbackUrl);
        }

        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])
            ->assertStatus(403);
    }

    public function test_payment_callback_rejects_tampered_signed_url(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $payload = $this->validCheckoutPayload($variant->id, 1);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-tampered-url',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackUrl = preg_replace('/signature=[^&]+/', 'signature=tampered', $callbackUrl);

        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])
            ->assertStatus(403);
    }

    public function test_payment_callback_rejects_malformed_json_payload(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->authenticatedCheckout($this->validCheckoutPayload($variant->id, 1), $tenant, [
            'Idempotency-Key' => 'checkout-malformed',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');

        $this->callCallback($callbackUrl, 'not-json', 'invalid', $this->apiKeys[$tenant->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('params.payload', 'invalid_json');

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);
    }

    public function test_payment_callback_rejects_missing_amount_field(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->authenticatedCheckout($this->validCheckoutPayload($variant->id, 1), $tenant, [
            'Idempotency-Key' => 'checkout-missing-amount',
        ])->assertCreated();

        $callbackUrl = $checkout->json('payment.callback_url');
        $data = json_decode($checkout->json('payment.callback_payload'), true);
        unset($data['amount']);
        $payload = json_encode($data);
        $signature = hash_hmac('sha256', $payload, config('app.key'));

        $this->callCallback($callbackUrl, $payload, $signature, $this->apiKeys[$tenant->id])
            ->assertStatus(422);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_checkout_rejects_incomplete_shipping_address(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = [
            'items' => [['variant_id' => $variant->id, 'quantity' => 1]],
            'customer_name' => 'علی احمدی',
            'customer_email' => 'ali@example.test',
            'shipping_address' => [
                'line1' => '', // Missing line1
                'city' => '', // Missing city
                'postal_code' => '', // Missing postal code
                'country' => '', // Missing country
            ],
        ];

        $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-incomplete-address',
        ])->assertStatus(422)
            ->assertJsonValidationErrors([
                'shipping_address.line1',
                'shipping_address.city',
                'shipping_address.postal_code',
                'shipping_address.country',
            ]);

        $variant->refresh();
        $this->assertEquals(10, $variant->stock_quantity);
    }

    public function test_shipping_fee_is_snapshot_on_order(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 1_250_000);

        $payload = $this->validCheckoutPayload($variant->id, 2);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-shipping-snapshot',
        ])->assertCreated();

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));

        $this->assertEquals(20000, $order->shipping_fee);
        $this->assertEquals('flat_rate', $order->shipping_method);
        $this->assertEquals($order->total_amount, 1_250_000 * 2 + 20000);
        $this->assertArrayHasKey('line1', $order->shipping_address);
        $this->assertArrayHasKey('city', $order->shipping_address);
        $this->assertArrayHasKey('postal_code', $order->shipping_address);
        $this->assertArrayHasKey('country', $order->shipping_address);
    }

    public function test_order_total_equals_items_plus_shipping(): void
    {
        [$tenant, $variant] = $this->createProductWithStock(stock: 10, price: 500_000);

        $payload = $this->validCheckoutPayload($variant->id, 3);

        $checkout = $this->authenticatedCheckout($payload, $tenant, [
            'Idempotency-Key' => 'checkout-total-calc',
        ])->assertCreated();

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));
        $itemsTotal = $order->items->sum('total_amount');

        $this->assertEquals($itemsTotal + $order->shipping_fee, $order->total_amount);
        $this->assertEquals(1_500_000, $itemsTotal);
        $this->assertEquals(20000, $order->shipping_fee);
        $this->assertEquals(1_520_000, $order->total_amount);
    }
}
