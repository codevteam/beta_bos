<?php

namespace Tests\Feature;

use App\Contracts\PaymentServiceInterface;
use App\Enums\MembershipRole;
use App\Enums\NotificationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Jobs\ProcessPaymentCallback;
use App\Jobs\SendTransactionalNotification;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\FakePaymentService;
use App\Services\TransactionalNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class PaymentCallbackRetryTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-RETRY'): array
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

    private function checkout(int $variantId, string $key, ?string $host = null): TestResponse
    {
        $tenantId = null;
        foreach ($this->tenantHosts as $id => $h) {
            if ($h === $host || $host === null) {
                $tenantId = $id;
                break;
            }
        }
        if ($tenantId === null) {
            $tenantId = array_key_last($this->tenantHosts);
        }
        $tenant = \App\Models\Tenant::findOrFail($tenantId);
        $customer = $this->createCustomer($tenant);
        return $this->actingAs($customer)->tenantRequest('post', '/api/v1/checkout', $this->validCheckoutPayload($variantId), null, $host, [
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

    /**
     * A FakePaymentService that simulates a transient provider outage for the
     * first $failFirst invocations and then behaves like the real service.
     */
    private function flakyService(int $failFirst): FakePaymentService
    {
        return new class(app(TransactionalNotifier::class), $failFirst) extends FakePaymentService
        {
            public int $calls = 0;

            public function __construct(TransactionalNotifier $notifier, private readonly int $failFirst)
            {
                parent::__construct($notifier);
            }

            public function handleCallback(string $payload, string $signature): void
            {
                $this->calls++;

                if ($this->calls <= $this->failFirst) {
                    throw new RuntimeException('Provider temporarily unavailable.');
                }

                parent::handleCallback($payload, $signature);
            }
        };
    }

    public function test_job_is_configured_with_five_attempts_and_explicit_backoff(): void
    {
        Queue::fake();

        ProcessPaymentCallback::dispatch('payload', 'signature');

        Queue::assertPushed(ProcessPaymentCallback::class, function (ProcessPaymentCallback $job) {
            return $job->tries === 5
                && $job->backoff === [60, 120, 300, 600, 900];
        });
    }

    public function test_transient_failure_is_retried_and_succeeds_on_second_attempt(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'retry-transient', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        $service = $this->flakyService(failFirst: 1);
        $job = new ProcessPaymentCallback($payload, $signature);

        try {
            $job->handle($service);
            $this->fail('Expected a transient failure on the first attempt.');
        } catch (RuntimeException $e) {
            $this->assertSame('Provider temporarily unavailable.', $e->getMessage());
        }

        // Between attempts the payment and the order stay consistent.
        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        // Second attempt, as the queue worker would retry the job.
        $job->handle($service);

        $this->assertSame(2, $service->calls);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));
        $this->assertNotNull($order->paid_at);
    }

    public function test_final_failure_after_max_attempts_keeps_payment_and_order_unchanged(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'retry-final', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        $service = $this->flakyService(failFirst: 5);
        $job = new ProcessPaymentCallback($payload, $signature);

        $failures = 0;

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            try {
                $job->handle($service);
            } catch (RuntimeException) {
                $failures++;
            }
        }

        $this->assertSame(5, $service->calls);
        $this->assertSame(5, $failures);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        $order = Order::withoutGlobalScopes()->find($checkout->json('order.id'));
        $this->assertNull($order->paid_at);

        // The failed() hook must not corrupt state either.
        $job->failed(new RuntimeException('exhausted retries'));

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_permanent_validation_failure_is_not_retried(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'retry-permanent', $host);

        $data = json_decode($checkout->json('payment.callback_payload'), true);
        $data['amount'] = 99_999_999;
        $tamperedPayload = json_encode($data);
        $tamperedSignature = hash_hmac('sha256', $tamperedPayload, config('app.key'));

        $service = $this->flakyService(failFirst: 0);
        $job = new ProcessPaymentCallback($tamperedPayload, $tamperedSignature);

        // The HMAC is valid but the amount mismatches the order snapshot: a
        // permanent failure. The job must fail fast and not consume retries.
        $job->handle($service);

        $this->assertSame(1, $service->calls);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);
    }

    public function test_notification_retry_is_a_separate_job_not_counted_as_payment_retry(): void
    {
        Queue::fake();

        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'retry-notif', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        // The HTTP callback pushes the payment retry job with its own policy.
        $this->callCallback(
            $checkout->json('payment.callback_url'),
            $payload,
            $signature,
            $this->apiKeys[$tenant->id],
        )->assertOk();

        Queue::assertPushed(ProcessPaymentCallback::class, function (ProcessPaymentCallback $pushed) {
            return $pushed->tries === 5
                && $pushed->backoff === [60, 120, 300, 600, 900];
        });

        // Run the payment job now (it was faked). It must complete and push
        // the notification as a *separate* job with its own retry policy.
        (new ProcessPaymentCallback($payload, $signature))
            ->handle(app(PaymentServiceInterface::class));

        Queue::assertPushed(SendTransactionalNotification::class, function (SendTransactionalNotification $pushed) {
            return $pushed->tries === 5
                && $pushed->backoff === [5, 15, 30];
        });

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        // The notification has not been delivered yet: its own retries are
        // pending and never counted against the payment job.
        $this->assertDatabaseHas('outbound_notifications', [
            'order_id' => $checkout->json('order.id'),
            'type' => 'payment.succeeded',
            'status' => NotificationStatus::Pending->value,
            'attempts' => 0,
        ]);
    }
}
