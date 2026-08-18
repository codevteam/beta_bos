<?php

namespace Tests\Feature;

use App\Contracts\PaymentServiceInterface;
use App\Enums\MembershipRole;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Jobs\ProcessPaymentCallback;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderStateHistory;
use App\Models\OutboundNotification;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\FakePaymentService;
use App\Services\TransactionalNotifier;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class PaymentCallbackIdempotencyTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-IDEMP'): array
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

    private function assertSingleSuccessOutcome(int $orderId): void
    {
        $payment = Payment::withoutGlobalScopes()->where('order_id', $orderId)->firstOrFail();

        $this->assertSame(1, PaymentAttempt::where('payment_id', $payment->id)->count());
        $this->assertSame(1, PaymentAttempt::where('payment_id', $payment->id)->where('status', PaymentStatus::Succeeded->value)->count());

        $this->assertSame(1, OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $orderId)
            ->where('type', 'payment.succeeded')
            ->count());

        $this->assertSame(1, OrderStateHistory::withoutGlobalScopes()
            ->where('order_id', $orderId)
            ->where('event', 'order.paid')
            ->count());

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::Paid->value,
        ]);

        $order = Order::withoutGlobalScopes()->find($orderId);
        $this->assertNotNull($order->paid_at);
        $this->assertNotNull($payment->succeeded_at);
    }

    public function test_sequential_duplicate_callback_creates_exactly_one_attempt_and_notification(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-sequential', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        // Both callbacks are accepted at the HTTP layer and both jobs run,
        // exactly like a provider double-delivery.
        foreach ([1, 2] as $i) {
            $this->callCallback(
                $checkout->json('payment.callback_url'),
                $payload,
                $signature,
                $this->apiKeys[$tenant->id],
            )->assertOk();

            (new ProcessPaymentCallback($payload, $signature))
                ->handle(app(PaymentServiceInterface::class));
        }

        $this->assertSingleSuccessOutcome($checkout->json('order.id'));
    }

    public function test_concurrent_duplicate_jobs_create_only_one_attempt_and_notification(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-concurrent', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        // Two workers pick up the two duplicate callbacks. Each job re-checks
        // the payment status inside its own transaction, so the outcome must
        // be identical regardless of which job is processed first.
        foreach ([0, 1] as $first) {
            $checkout = $this->checkout($variant->id, 'idemp-concurrent-'.$first, $host);
            $payload = $checkout->json('payment.callback_payload');
            $signature = $checkout->json('payment.callback_signature');

            $jobs = [
                new ProcessPaymentCallback($payload, $signature),
                new ProcessPaymentCallback($payload, $signature),
            ];

            // Process both orders: A→B and B→A.
            foreach ($first === 0 ? $jobs : array_reverse($jobs) as $job) {
                $job->handle(app(PaymentServiceInterface::class));
            }

            $this->assertSingleSuccessOutcome($checkout->json('order.id'));
        }
    }

    public function test_database_constraint_rejects_duplicate_callback_delivery(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-constraint', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        (new ProcessPaymentCallback($payload, $signature))
            ->handle(app(PaymentServiceInterface::class));

        $payment = Payment::withoutGlobalScopes()->where('order_id', $checkout->json('order.id'))->firstOrFail();
        $attempt = PaymentAttempt::where('payment_id', $payment->id)->firstOrFail();

        // Simulate the losing race: a second job that already passed its own
        // status re-check tries to write the same callback event again. The
        // unique index on callback_key must reject it and roll the whole
        // transaction back.
        $rejected = false;

        try {
            DB::transaction(function () use ($payment, $attempt): void {
                PaymentAttempt::create([
                    'payment_id' => $payment->id,
                    'callback_key' => $attempt->callback_key,
                    'status' => PaymentStatus::Succeeded->value,
                    'provider_ref' => $payment->provider_payment_id,
                    'provider_status' => 'succeeded',
                ]);
            });
        } catch (QueryException $e) {
            $rejected = true;
        }

        $this->assertTrue($rejected);

        $this->assertSame(1, PaymentAttempt::where('payment_id', $payment->id)->count());
        $this->assertSame(1, OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('type', 'payment.succeeded')
            ->count());
    }

    public function test_failed_and_retried_attempts_are_recorded_as_history(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-history', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        $payment = Payment::withoutGlobalScopes()->where('order_id', $checkout->json('order.id'))->firstOrFail();

        // A legitimate failed provider attempt (no callback event yet, so no
        // callback_key) is part of the attempt history.
        PaymentAttempt::create([
            'payment_id' => $payment->id,
            'status' => PaymentStatus::Failed->value,
            'provider_ref' => $payment->provider_payment_id,
            'provider_status' => 'declined',
            'failure_reason' => 'Provider declined the transaction.',
        ]);

        $this->assertSame(1, PaymentAttempt::where('payment_id', $payment->id)->count());

        // The successful callback is a later, distinct attempt.
        (new ProcessPaymentCallback($payload, $signature))
            ->handle(app(PaymentServiceInterface::class));

        $attempts = PaymentAttempt::where('payment_id', $payment->id)->orderBy('id')->get();

        $this->assertSame(2, $attempts->count());
        $this->assertSame(1, $attempts->where('status', PaymentStatus::Failed->value)->count());
        $this->assertSame(1, $attempts->where('status', PaymentStatus::Succeeded->value)->count());
        $this->assertNotNull($attempts->firstWhere('status', PaymentStatus::Failed->value)->failure_reason);
        $this->assertNotNull($attempts->firstWhere('status', PaymentStatus::Succeeded->value)->callback_key);

        $this->assertSame(1, OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('type', 'payment.succeeded')
            ->count());

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_rollback_after_duplicate_constraint_failure_keeps_state_consistent(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-rollback', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        (new ProcessPaymentCallback($payload, $signature))
            ->handle(app(PaymentServiceInterface::class));

        $payment = Payment::withoutGlobalScopes()->where('order_id', $checkout->json('order.id'))->firstOrFail();
        $attempt = PaymentAttempt::where('payment_id', $payment->id)->firstOrFail();

        // A losing transaction writes a duplicate callback event AND tries to
        // mutate the payment. The unique index failure must roll everything
        // back so the committed state stays exactly-once.
        try {
            DB::transaction(function () use ($payment, $attempt): void {
                $payment->update([
                    'status' => PaymentStatus::Failed->value,
                    'failed_at' => now(),
                ]);

                PaymentAttempt::create([
                    'payment_id' => $payment->id,
                    'callback_key' => $attempt->callback_key,
                    'status' => PaymentStatus::Succeeded->value,
                    'provider_ref' => $payment->provider_payment_id,
                    'provider_status' => 'succeeded',
                ]);
            });

            $this->fail('Expected the duplicate callback_key insert to fail.');
        } catch (QueryException) {
            // expected
        }

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => PaymentStatus::Succeeded->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $this->assertSame(1, PaymentAttempt::where('payment_id', $payment->id)->count());
        $this->assertSame(1, OutboundNotification::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('type', 'payment.succeeded')
            ->count());
        $this->assertSame(1, OrderStateHistory::withoutGlobalScopes()
            ->where('order_id', $checkout->json('order.id'))
            ->where('event', 'order.paid')
            ->count());
    }

    public function test_payment_and_order_stay_consistent_after_retry(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'idemp-retry', $host);

        $payload = $checkout->json('payment.callback_payload');
        $signature = $checkout->json('payment.callback_signature');

        $service = new class(app(TransactionalNotifier::class), 1) extends FakePaymentService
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

        $job = new ProcessPaymentCallback($payload, $signature);

        try {
            $job->handle($service);
            $this->fail('Expected a transient failure on the first attempt.');
        } catch (RuntimeException) {
            // transient failure: payment and order stay pending
        }

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        // A duplicate arrives while the payment is still pending, then the
        // retry succeeds. Still exactly one attempt and one notification.
        $this->callCallback(
            $checkout->json('payment.callback_url'),
            $payload,
            $signature,
            $this->apiKeys[$tenant->id],
        )->assertOk();

        $job->handle($service);

        $this->assertSingleSuccessOutcome($checkout->json('order.id'));
    }

    public function test_cross_tenant_callback_is_rejected_and_state_unchanged(): void
    {
        [$tenantA, $variantA] = $this->createProductWithStock(sku: 'SKU-IDEMP-A');
        $tenantB = Tenant::factory()->create(['slug' => 'idemp-tenant-b']);
        Store::factory()->for($tenantB)->create();
        [$tenantB] = $this->setUpTenantMember(tenant: $tenantB);

        $checkout = $this->checkout($variantA->id, 'idemp-cross', $this->tenantHosts[$tenantA->id]);

        $response = $this->callCallback(
            $checkout->json('payment.callback_url'),
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenantB->id],
        );

        $response->assertStatus(401);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::PendingPayment->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Pending->value,
        ]);

        $payment = Payment::withoutGlobalScopes()->where('order_id', $checkout->json('order.id'))->firstOrFail();
        $this->assertSame(0, PaymentAttempt::where('payment_id', $payment->id)->count());
    }
}
