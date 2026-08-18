<?php

namespace Tests\Feature;

use App\Contracts\NotificationServiceInterface;
use App\Contracts\PaymentServiceInterface;
use App\Enums\MembershipRole;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Jobs\ProcessPaymentCallback;
use App\Jobs\SendTransactionalNotification;
use App\Models\Category;
use App\Models\OutboundNotification;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class OrderNotificationTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-NOTIF'): array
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

    private function checkout(Tenant $tenant, int $variantId, string $key): TestResponse
    {
        $customer = $this->createCustomer($tenant);

        return $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', $this->validCheckoutPayload($variantId), null, $this->tenantHosts[$tenant->id], [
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

    public function test_payment_success_records_and_dispatches_notification(): void
    {
        Queue::fake();

        [$tenant, $variant] = $this->createProductWithStock();
        $checkout = $this->checkout($tenant, $variant->id, 'notif-payment');

        $this->callCallback(
            $checkout->json('payment.callback_url'),
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        )->assertOk();

        // The payment callback is queued; run it as the worker would.
        (new ProcessPaymentCallback(
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
        ))->handle(app(PaymentServiceInterface::class));

        $this->assertDatabaseHas('outbound_notifications', [
            'tenant_id' => $tenant->id,
            'order_id' => $checkout->json('order.id'),
            'type' => 'payment.succeeded',
            'channel' => 'fake',
            'status' => NotificationStatus::Pending->value,
            'attempts' => 0,
        ]);

        Queue::assertPushed(SendTransactionalNotification::class);
    }

    public function test_job_marks_notification_sent_on_success(): void
    {
        Queue::fake();

        [$tenant, $variant] = $this->createProductWithStock();
        $checkout = $this->checkout($tenant, $variant->id, 'notif-sent');

        $this->callCallback(
            $checkout->json('payment.callback_url'),
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        )->assertOk();

        // The payment callback is queued; run it as the worker would.
        (new ProcessPaymentCallback(
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
        ))->handle(app(PaymentServiceInterface::class));

        $notification = OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('type', 'payment.succeeded')
            ->firstOrFail();

        (new SendTransactionalNotification($notification->id))
            ->handle(app(NotificationServiceInterface::class));

        $notification->refresh();
        $this->assertSame(NotificationStatus::Sent, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->sent_at);
    }

    public function test_notification_failure_does_not_fail_payment(): void
    {
        $this->app->instance(NotificationServiceInterface::class, new class implements NotificationServiceInterface
        {
            public function send(string $type, string $channel, array $payload): void
            {
                throw new RuntimeException('Notification provider unavailable.');
            }
        });

        // No Queue::fake(): the sync queue runs the job inline, so a throwing
        // provider must still never fail the payment callback.
        [$tenant, $variant] = $this->createProductWithStock();
        $checkout = $this->checkout($tenant, $variant->id, 'notif-fail');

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

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $notification = OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('type', 'payment.succeeded')
            ->firstOrFail();

        $this->assertSame(NotificationStatus::Failed, $notification->status);
        $this->assertSame(1, $notification->attempts);
        $this->assertNotNull($notification->last_error);
    }

    public function test_cancel_records_and_dispatches_notification(): void
    {
        Queue::fake();

        [$tenant, $variant, $ownerToken] = $this->createProductWithStock();
        $checkout = $this->checkout($tenant, $variant->id, 'notif-cancel');

        $this->tenantRequest('post', '/api/v1/store/orders/'.$checkout->json('order.id').'/cancel', token: $ownerToken)
            ->assertOk();

        $this->assertDatabaseHas('outbound_notifications', [
            'tenant_id' => $tenant->id,
            'order_id' => $checkout->json('order.id'),
            'type' => 'order.cancelled',
            'status' => NotificationStatus::Pending->value,
            'attempts' => 0,
        ]);

        Queue::assertPushed(SendTransactionalNotification::class);
    }

    public function test_replayed_callback_does_not_duplicate_notification(): void
    {
        Queue::fake();

        [$tenant, $variant] = $this->createProductWithStock();
        $checkout = $this->checkout($tenant, $variant->id, 'notif-replay');
        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        $this->callCallback($checkout->json('payment.callback_url'), $payload, $signature, $this->apiKeys[$tenant->id])->assertOk();
        $this->callCallback($checkout->json('payment.callback_url'), $payload, $signature, $this->apiKeys[$tenant->id])->assertOk();

        // Run each queued callback as the worker would: the first succeeds,
        // the replayed one must not record a duplicate notification.
        (new ProcessPaymentCallback($payload, $signature))->handle(app(PaymentServiceInterface::class));
        (new ProcessPaymentCallback($payload, $signature))->handle(app(PaymentServiceInterface::class));

        $this->assertSame(1, OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->count());
    }
}
