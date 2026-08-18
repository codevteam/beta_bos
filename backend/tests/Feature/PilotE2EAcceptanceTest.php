<?php

namespace Tests\Feature;

use App\Enums\MembershipRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * End-to-end pilot acceptance test.
 *
 * Covers the full journey from store registration to customer order:
 * 1. Register a store from the main site.
 * 2. Log in as the store owner in store-admin.
 * 3. Create category, product, and variant.
 * 4. Upload product media (fallback upload path).
 * 5. Confirm product visibility in storefront.
 * 6. Register a customer in storefront.
 * 7. Add product to cart.
 * 8. Checkout with shipping address.
 * 9. Complete sandbox payment with FakePaymentService.
 * 10. View the order in storefront and store-admin.
 */
class PilotE2EAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    private const BASE_DOMAIN = 'beta-bos.test';

    private Tenant $tenant;

    private User $owner;

    private string $apiKey;

    private string $ownerBearerToken;

    private string $storeHost;

    private string $panelHost;

    private User $customer;

    private Product $product;

    private ProductVariant $variant;

    // ── Helpers ───────────────────────────────────────────────────────

    /**
     * Flush session to clear any cached authenticated user.
     */
    private function flushAuthSession(): void
    {
        $this->app['session']->flush();
        $this->app['auth']->forgetGuards();
    }

    /**
     * Make a store-admin request with Bearer token auth.
     * Flushes session first to avoid EnsureFrontendRequestsAreStateful
     * picking up a stale session user.
     */
    private function storeAdminRequest(string $method, string $uri, ?string $token = null, array $data = []): TestResponse
    {
        $this->flushAuthSession();

        $headers = [
            'Host' => $this->panelHost,
            'X-Store-Api-Key' => $this->apiKey,
        ];
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer '.$token;
        }

        return $this->json(strtoupper($method), 'http://'.$this->panelHost.$uri, $data, $headers);
    }

    /**
     * Make a storefront request (no auth, or customer auth).
     */
    private function storefrontRequest(string $method, string $uri, ?User $authUser = null, array $data = []): TestResponse
    {
        if ($authUser !== null) {
            return $this->actingAs($authUser, 'web')
                ->json(strtoupper($method), 'http://'.$this->storeHost.$uri, $data, [
                    'Host' => $this->storeHost,
                ]);
        }

        // Flush session to ensure no stale auth leaks into storefront requests.
        $this->flushAuthSession();

        return $this->json(strtoupper($method), 'http://'.$this->storeHost.$uri, $data, [
            'Host' => $this->storeHost,
        ]);
    }

    // ── Step 1: Register store ────────────────────────────────────────

    private function registerStore(): TestResponse
    {
        $response = $this->withHeaders(['Host' => 'register-pilot.'.self::BASE_DOMAIN])
            ->postJson('http://register-pilot.'.self::BASE_DOMAIN.'/api/v1/store/register', [
                'store_name' => 'Pilot Test Store',
                'manager_first_name' => 'مهدی',
                'manager_last_name' => 'رضایی',
                'email' => 'pilot-owner@example.test',
                'password' => 'PilotPass1!',
                'password_confirmation' => 'PilotPass1!',
            ]);

        $response->assertOk();

        $userId = $response->json('user.id');
        $tenantId = $response->json('tenant.id');
        $this->apiKey = $response->json('api_key');

        $this->tenant = Tenant::withoutGlobalScopes()->find($tenantId);
        $this->owner = User::withoutGlobalScopes()->find($userId);

        $this->ownerBearerToken = $this->owner->createToken('pilot-test')->plainTextToken;

        $slug = 'store-'.$userId;
        $this->storeHost = $slug.'.'.self::BASE_DOMAIN;
        $this->panelHost = 'panel.'.$slug.'.'.self::BASE_DOMAIN;

        $this->assertDatabaseHas('users', ['email' => 'pilot-owner@example.test']);
        $this->assertDatabaseHas('tenants', ['id' => $tenantId, 'status' => 'active']);
        $this->assertDatabaseHas('stores', ['tenant_id' => $tenantId]);
        $this->assertDatabaseHas('domains', ['host' => $this->storeHost, 'type' => 'subdomain', 'status' => 'active']);
        $this->assertDatabaseHas('domains', ['host' => $this->panelHost, 'type' => 'store_admin', 'status' => 'active']);
        $this->assertDatabaseHas('tenant_memberships', [
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('api_keys', ['tenant_id' => $tenantId, 'is_active' => true]);

        // Flush the session from registration so it does not leak into
        // subsequent store-admin or storefront requests.
        $this->flushAuthSession();

        return $response;
    }

    // ── Step 2: Login store owner ─────────────────────────────────────

    private function loginStoreOwner(): TestResponse
    {
        $response = $this->storeAdminRequest('post', '/api/v1/store/auth/login', null, [
            'email' => 'pilot-owner@example.test',
            'password' => 'PilotPass1!',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.email', 'pilot-owner@example.test')
            ->assertJsonPath('membership.role', MembershipRole::TenantOwner->value)
            ->assertJsonPath('membership.tenant_id', $this->tenant->id)
            ->assertHeader('X-Request-Id');

        // Flush session after login to prevent session-based auth from
        // interfering with later customer or token-based requests.
        $this->flushAuthSession();

        return $response;
    }

    // ── Step 3: Create category, product, variant ─────────────────────

    private function createCategoryProductVariant(): void
    {
        // 3a. Create category
        $categoryResponse = $this->storeAdminRequest('post', '/api/v1/store/categories', $this->ownerBearerToken, [
            'name' => 'Electronics',
            'slug' => 'electronics',
            'status' => 'active',
        ]);

        $categoryResponse->assertCreated()
            ->assertJsonPath('name', 'Electronics')
            ->assertJsonPath('status', 'active');

        $categoryId = $categoryResponse->json('id');

        // 3b. Create product (draft first, activate after variant)
        $productResponse = $this->storeAdminRequest('post', '/api/v1/store/products', $this->ownerBearerToken, [
            'name' => 'Wireless Headphones',
            'slug' => 'wireless-headphones',
            'category_id' => $categoryId,
            'description' => 'High-quality wireless headphones',
            'status' => 'draft',
        ]);

        $productResponse->assertCreated()
            ->assertJsonPath('name', 'Wireless Headphones')
            ->assertJsonPath('status', 'draft');

        $productId = $productResponse->json('id');
        $this->product = Product::withoutGlobalScopes()->find($productId);

        // 3c. Create variant
        $variantResponse = $this->storeAdminRequest('post', '/api/v1/store/products/'.$productId.'/variants', $this->ownerBearerToken, [
            'sku' => 'WH-001',
            'name' => 'Black Edition',
            'price' => 1_500_000,
            'stock_quantity' => 50,
            'status' => 'active',
        ]);

        $variantResponse->assertCreated()
            ->assertJsonPath('sku', 'WH-001')
            ->assertJsonPath('price', 1_500_000)
            ->assertJsonPath('stock_quantity', 50)
            ->assertJsonPath('status', 'active');

        $variantId = $variantResponse->json('id');
        $this->variant = ProductVariant::withoutGlobalScopes()->find($variantId);

        // 3d. Activate product (now has an active variant)
        $updateResponse = $this->storeAdminRequest('patch', '/api/v1/store/products/'.$productId, $this->ownerBearerToken, [
            'status' => 'active',
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('status', 'active');
    }

    // ── Step 4: Upload product media ──────────────────────────────────

    private function uploadProductMedia(): void
    {
        $file = UploadedFile::fake()->image('headphones.jpg', 800, 600, 90);

        $response = $this->storeAdminRequest('post', '/api/v1/store/products/'.$this->product->id.'/media', $this->ownerBearerToken, [
            'file' => $file,
            'visibility' => 'public',
        ]);

        $response->assertCreated()
            ->assertJsonPath('original_name', 'headphones.jpg')
            ->assertJsonPath('mime_type', 'image/jpeg')
            ->assertJsonPath('visibility', 'public')
            ->assertJsonPath('preview_url', fn ($v) => ! empty($v));

        $this->assertDatabaseHas('media_assets', [
            'tenant_id' => $this->tenant->id,
            'collection' => 'product',
            'original_name' => 'headphones.jpg',
            'visibility' => 'public',
            'status' => 'active',
        ]);
    }

    // ── Step 5: Confirm storefront visibility ─────────────────────────

    private function confirmStorefrontVisibility(): void
    {
        $productsResponse = $this->storefrontRequest('get', '/api/v1/public/products');

        $productsResponse->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.name', 'Wireless Headphones')
            ->assertJsonPath('products.0.status', 'active')
            ->assertJsonPath('products.0.variants.0.sku', 'WH-001')
            ->assertJsonPath('products.0.variants.0.price', 1_500_000)
            ->assertJsonPath('products.0.media.0.original_name', 'headphones.jpg')
            ->assertJsonPath('products.0.media.0.visibility', 'public');

        $detailResponse = $this->storefrontRequest('get', '/api/v1/public/products/wireless-headphones');

        $detailResponse->assertOk()
            ->assertJsonPath('name', 'Wireless Headphones')
            ->assertJsonPath('variants.0.sku', 'WH-001')
            ->assertJsonPath('media.0.original_name', 'headphones.jpg');

        $categoriesResponse = $this->storefrontRequest('get', '/api/v1/public/categories');

        $categoriesResponse->assertOk()
            ->assertJsonCount(1, 'categories')
            ->assertJsonPath('categories.0.name', 'Electronics');
    }

    // ── Step 6: Register customer ─────────────────────────────────────

    private function registerCustomer(): void
    {
        $response = $this->storefrontRequest('post', '/api/v1/storefront/auth/register', null, [
            'first_name' => 'سارا',
            'last_name' => 'احمدی',
            'email' => 'sara.pilot@example.test',
            'password' => 'CustomerPass1!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('user.email', 'sara.pilot@example.test')
            ->assertJsonPath('user.name', 'سارا احمدی')
            ->assertJsonMissing(['password', 'token', 'api_key']);

        $userId = $response->json('user.id');
        $this->customer = User::withoutGlobalScopes()->find($userId);

        $this->assertDatabaseHas('tenant_memberships', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $userId,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        // Flush session after customer registration to prevent session-based
        // auth from leaking into later owner/store-admin requests.
        $this->flushAuthSession();
    }

    // ── Step 7: Add product to cart ───────────────────────────────────

    private function addToCart(): array
    {
        $addResponse = $this->storefrontRequest('post', '/api/v1/cart/items', $this->customer, [
            'variant_id' => $this->variant->id,
            'quantity' => 2,
        ]);

        $addResponse->assertCreated()
            ->assertJsonPath('item.variant_id', $this->variant->id)
            ->assertJsonPath('item.quantity', 2)
            ->assertJsonPath('item.price', 1_500_000)
            ->assertJsonPath('item.total_amount', 3_000_000);

        $cartResponse = $this->storefrontRequest('get', '/api/v1/cart', $this->customer);

        $cartResponse->assertOk()
            ->assertJsonPath('cart.items_count', 1)
            ->assertJsonPath('cart.total_amount', 3_000_000);

        return $cartResponse->json('cart');
    }

    // ── Step 8: Checkout with shipping address ────────────────────────

    private function checkout(): TestResponse
    {
        $payload = [
            'customer_name' => 'سارا احمدی',
            'customer_email' => 'sara.pilot@example.test',
            'shipping_address' => [
                'line1' => 'خیابان ولیعصر ۱۵',
                'line2' => 'پلاک ۱۰',
                'city' => 'تهران',
                'postal_code' => '1234567890',
                'country' => 'IR',
            ],
            'notes' => 'Please deliver in the morning.',
        ];

        $response = $this->actingAs($this->customer, 'web')
            ->json('POST', 'http://'.$this->storeHost.'/api/v1/checkout', $payload, [
                'Host' => $this->storeHost,
                'Idempotency-Key' => 'pilot-e2e-checkout-001',
            ]);

        $response->assertCreated()
            ->assertJsonPath('order.status', 'pending_payment')
            ->assertJsonPath('order.total_amount', 3_000_000 + 20_000)
            ->assertJsonPath('order.shipping_fee', 20_000)
            ->assertJsonPath('order.shipping_method', 'flat_rate')
            ->assertJsonPath('order.currency', 'IRR')
            ->assertJsonPath('order.customer_name', 'سارا احمدی')
            ->assertJsonPath('order.items.0.sku', 'WH-001')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.items.0.price', 1_500_000)
            ->assertJsonPath('order.payment.status', 'pending')
            ->assertJsonPath('payment.provider_payment_id', fn ($v) => str_starts_with($v, 'fake_'))
            ->assertJsonPath('payment.callback_url', fn ($v) => str_contains($v, '/api/v1/payments/callback'))
            ->assertJsonPath('payment.callback_payload', fn ($v) => is_string($v))
            ->assertJsonPath('payment.callback_signature', fn ($v) => ! empty($v));

        $this->variant->refresh();
        $this->assertEquals(48, $this->variant->stock_quantity);

        $this->assertDatabaseHas('orders', [
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->customer->id,
            'status' => OrderStatus::PendingPayment->value,
            'total_amount' => 3_020_000,
            'currency' => 'IRR',
            'shipping_fee' => 20_000,
            'shipping_method' => 'flat_rate',
            'idempotency_key' => 'pilot-e2e-checkout-001',
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $response->json('order.id'),
            'status' => PaymentStatus::Pending->value,
            'amount' => 3_020_000,
        ]);

        // Flush session after checkout.
        $this->flushAuthSession();

        return $response;
    }

    // ── Step 9: Complete sandbox payment ──────────────────────────────

    private function completePayment(TestResponse $checkoutResponse): void
    {
        $callbackUrl = $checkoutResponse->json('payment.callback_url');
        $callbackPayload = $checkoutResponse->json('payment.callback_payload');
        $callbackSignature = $checkoutResponse->json('payment.callback_signature');

        $callbackResponse = $this->call('POST', $callbackUrl, [], [], [], [
            'HTTP_X_SIGNATURE' => $callbackSignature,
            'HTTP_X_STORE_API_KEY' => $this->apiKey,
            'CONTENT_TYPE' => 'application/json',
        ], $callbackPayload);

        $callbackResponse->assertOk();

        $orderId = $checkoutResponse->json('order.id');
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

    // ── Step 10: View order ───────────────────────────────────────────

    private function viewOrder(int $orderId): void
    {
        // 10a. Customer views order list in storefront
        $customerOrders = $this->storefrontRequest('get', '/api/v1/orders', $this->customer);

        $customerOrders->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $orderId)
            ->assertJsonPath('orders.0.status', 'paid')
            ->assertJsonPath('orders.0.total_amount', 3_020_000)
            ->assertJsonPath('orders.0.payment.status', 'succeeded');

        // 10b. Customer views order detail
        $customerDetail = $this->storefrontRequest('get', '/api/v1/orders/'.$orderId, $this->customer);

        $customerDetail->assertOk()
            ->assertJsonPath('order.id', $orderId)
            ->assertJsonPath('order.status', 'paid')
            ->assertJsonPath('order.shipping_fee', 20_000)
            ->assertJsonPath('order.shipping_method', 'flat_rate')
            ->assertJsonPath('order.items.0.sku', 'WH-001')
            ->assertJsonPath('order.payment.status', 'succeeded');

        // 10c. Store owner views order list in store-admin
        $ownerOrders = $this->storeAdminRequest('get', '/api/v1/store/orders', $this->ownerBearerToken);

        $ownerOrders->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $orderId)
            ->assertJsonPath('orders.0.status', 'paid')
            ->assertJsonPath('orders.0.customer_name', 'سارا احمدی');

        // 10d. Store owner views order detail
        $ownerDetail = $this->storeAdminRequest('get', '/api/v1/store/orders/'.$orderId, $this->ownerBearerToken);

        $ownerDetail->assertOk()
            ->assertJsonPath('order.id', $orderId)
            ->assertJsonPath('order.items.0.sku', 'WH-001')
            ->assertJsonPath('order.payment.status', 'succeeded');
    }

    // ── Main test ─────────────────────────────────────────────────────

    #[Test]
    public function full_pilot_journey_from_registration_to_order(): void
    {
        // Step 1: Register store
        $this->registerStore();

        // Step 2: Login as store owner
        $this->loginStoreOwner();

        // Step 3: Create category, product, variant
        $this->createCategoryProductVariant();

        // Step 4: Upload media
        $this->uploadProductMedia();

        // Step 5: Confirm visibility in storefront
        $this->confirmStorefrontVisibility();

        // Step 6: Register customer
        $this->registerCustomer();

        // Step 7: Add to cart
        $this->addToCart();

        // Step 8: Checkout
        $checkoutResponse = $this->checkout();

        // Step 9: Complete payment
        $this->completePayment($checkoutResponse);

        // Step 10: View order
        $orderId = $checkoutResponse->json('order.id');
        $this->viewOrder($orderId);

        // ── Cross-cutting verifications ────────────────────────────────

        $order = Order::withoutGlobalScopes()->find($orderId);
        $this->assertNotNull($order);
        $this->assertSame(3_000_000, $order->total_amount - $order->shipping_fee);
        $this->assertSame(20_000, $order->shipping_fee);
        $this->assertSame('flat_rate', $order->shipping_method);
        $this->assertSame('IRR', $order->currency);
        $this->assertNotNull($order->paid_at);

        $this->variant->refresh();
        $this->assertSame(48, $this->variant->stock_quantity);
    }

    // ── Isolation tests ───────────────────────────────────────────────

    #[Test]
    public function customer_order_is_scoped_to_own_tenant(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();
        $this->registerCustomer();
        $this->addToCart();
        $checkoutResponse = $this->checkout();
        $this->completePayment($checkoutResponse);

        // Set up tenant B
        $tenantB = Tenant::factory()->create(['slug' => 'tenant-b-isolation']);
        Store::factory()->for($tenantB)->create();
        $hostB = $tenantB->slug.'.'.self::BASE_DOMAIN;
        Domain::factory()->for($tenantB)->active()->create([
            'host' => $hostB,
            'type' => 'subdomain',
            'is_primary' => true,
        ]);

        $userB = User::factory()->create();
        $keyB = ApiKey::generateKey();
        ApiKey::create([
            'tenant_id' => $tenantB->id,
            'name' => 'Tenant B Key',
            'key_hash' => ApiKey::hashKey($keyB),
            'key_prefix' => substr($keyB, 0, 16),
            'scopes' => ['orders_read', 'catalog_read'],
            'is_active' => true,
            'created_by' => $userB->id,
        ]);

        TenantMembership::create([
            'tenant_id' => $tenantB->id,
            'user_id' => $userB->id,
            'role' => MembershipRole::TenantOwner->value,
            'status' => 'active',
        ]);
        $tokenB = $userB->createToken('test')->plainTextToken;

        $this->flushAuthSession();

        // Tenant B store-admin must not see tenant A's order
        $this->json('GET', 'http://'.$hostB.'/api/v1/store/orders', [], [
            'Host' => $hostB,
            'X-Store-Api-Key' => $keyB,
            'Authorization' => 'Bearer '.$tokenB,
        ])->assertOk()
            ->assertJsonCount(0, 'orders');

        // Tenant B customer must not see tenant A's order
        $customerB = User::factory()->create();
        TenantMembership::create([
            'tenant_id' => $tenantB->id,
            'user_id' => $customerB->id,
            'role' => MembershipRole::Customer->value,
            'status' => 'active',
        ]);

        $this->actingAs($customerB, 'web')
            ->json('GET', 'http://'.$hostB.'/api/v1/orders', [], [
                'Host' => $hostB,
            ])
            ->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    #[Test]
    public function storefront_requires_customer_auth_for_cart(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();

        // Public storefront products should work without auth.
        $this->storefrontRequest('get', '/api/v1/public/products')
            ->assertOk();

        // Cart requires customer authentication (not API key).
        $this->storefrontRequest('get', '/api/v1/cart')
            ->assertUnauthorized();
    }

    #[Test]
    public function checkout_rejects_guest_with_401(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();

        $this->flushAuthSession();

        $this->json('POST', 'http://'.$this->storeHost.'/api/v1/checkout', [
            'items' => [['variant_id' => $this->variant->id, 'quantity' => 1]],
            'customer_name' => 'Guest',
            'customer_email' => 'guest@test.test',
            'shipping_address' => [
                'line1' => 'Street 1',
                'city' => 'Tehran',
                'postal_code' => '12345',
                'country' => 'IR',
            ],
        ], [
            'Host' => $this->storeHost,
            'Idempotency-Key' => 'guest-checkout-reject',
        ])->assertUnauthorized();
    }

    #[Test]
    public function idempotent_checkout_returns_same_order(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();
        $this->registerCustomer();
        $this->addToCart();

        $payload = [
            'customer_name' => 'سارا احمدی',
            'customer_email' => 'sara.pilot@example.test',
            'shipping_address' => [
                'line1' => 'خیابان ولیعصر ۱۵',
                'city' => 'تهران',
                'postal_code' => '1234567890',
                'country' => 'IR',
            ],
        ];

        $r1 = $this->actingAs($this->customer, 'web')
            ->json('POST', 'http://'.$this->storeHost.'/api/v1/checkout', $payload, [
                'Host' => $this->storeHost,
                'Idempotency-Key' => 'idempotent-e2e',
            ])->assertCreated();

        $orderCount = Order::withoutGlobalScopes()->count();

        $this->flushAuthSession();

        $r2 = $this->actingAs($this->customer, 'web')
            ->json('POST', 'http://'.$this->storeHost.'/api/v1/checkout', $payload, [
                'Host' => $this->storeHost,
                'Idempotency-Key' => 'idempotent-e2e',
            ])->assertOk();

        $this->assertEquals($r1->json('order.id'), $r2->json('order.id'));
        $this->assertEquals($orderCount, Order::withoutGlobalScopes()->count());
    }

    #[Test]
    public function payment_callback_replay_is_idempotent(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();
        $this->registerCustomer();
        $this->addToCart();

        $checkoutResponse = $this->checkout();
        $callbackUrl = $checkoutResponse->json('payment.callback_url');
        $callbackPayload = $checkoutResponse->json('payment.callback_payload');
        $callbackSignature = $checkoutResponse->json('payment.callback_signature');

        $this->call('POST', $callbackUrl, [], [], [], [
            'HTTP_X_SIGNATURE' => $callbackSignature,
            'HTTP_X_STORE_API_KEY' => $this->apiKey,
            'CONTENT_TYPE' => 'application/json',
        ], $callbackPayload)->assertOk();

        $this->call('POST', $callbackUrl, [], [], [], [
            'HTTP_X_SIGNATURE' => $callbackSignature,
            'HTTP_X_STORE_API_KEY' => $this->apiKey,
            'CONTENT_TYPE' => 'application/json',
        ], $callbackPayload)->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $checkoutResponse->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);
    }

    #[Test]
    public function order_price_snapshot_does_not_change_after_checkout(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();
        $this->registerCustomer();
        $this->addToCart();
        $checkoutResponse = $this->checkout();

        $this->variant->update(['price' => 9_999_999]);

        $order = Order::withoutGlobalScopes()->find($checkoutResponse->json('order.id'));
        $this->assertSame(1_500_000, $order->items->first()->price);
        $this->assertSame(3_020_000, $order->total_amount);
    }

    #[Test]
    public function no_secret_in_response_payloads(): void
    {
        $this->registerStore();
        $this->loginStoreOwner();
        $this->createCategoryProductVariant();
        $this->registerCustomer();
        $this->addToCart();
        $checkoutResponse = $this->checkout();

        $checkoutJson = $checkoutResponse->json();
        $jsonString = json_encode($checkoutJson);

        $this->assertStringNotContainsString('storage_key', $jsonString);
        $this->assertStringNotContainsString('password', $jsonString);
        $this->assertStringNotContainsString('secret', $jsonString);

        $callbackPayload = json_decode($checkoutResponse->json('payment.callback_payload'), true);
        $this->assertArrayNotHasKey('secret', $callbackPayload);
        $this->assertArrayNotHasKey('token', $callbackPayload);
    }
}
