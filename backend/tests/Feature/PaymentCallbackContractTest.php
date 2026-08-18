<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\Tenant;
use App\Enums\MembershipRole;
use App\Models\ProductVariant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\Helpers\ActsAsTenantMember;
use Tests\TestCase;

class PaymentCallbackContractTest extends TestCase
{
    use ActsAsTenantMember, RefreshDatabase;

    private function createProductWithStock(int $stock = 10, int $price = 1_250_000, string $sku = 'SKU-CONTRACT'): array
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
        // Determine tenant from host to create a customer membership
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

    private function signedPayload(string $callbackPayload, callable $mutate): array
    {
        $data = json_decode($callbackPayload, true);
        $data = $mutate($data);
        $payload = json_encode($data);
        $signature = hash_hmac('sha256', $payload, config('app.key'));

        return [$payload, $signature];
    }

    private function assertPaymentUnchanged(int $orderId): void
    {
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::PendingPayment->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $orderId,
            'status' => PaymentStatus::Pending->value,
        ]);

        $this->assertNull(Order::withoutGlobalScopes()->find($orderId)->paid_at);

        $payment = Payment::withoutGlobalScopes()->where('order_id', $orderId)->firstOrFail();
        $this->assertSame(0, PaymentAttempt::where('payment_id', $payment->id)->count());
    }

    private function assertNoSensitiveData(TestResponse $response, string $payload, string $signature, array $secrets = []): void
    {
        $body = $response->getContent();

        $this->assertStringNotContainsString($payload, $body);
        $this->assertStringNotContainsString($signature, $body);

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }

        $this->assertDoesNotMatchRegularExpression('/#\d+\s/', $body);
        $this->assertStringNotContainsString('Stack trace', $body);
        $this->assertStringNotContainsString('vendor/', $body);
    }

    public function test_valid_temporary_signed_callback_url_is_accepted(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-valid', $host);

        $callbackUrl = $checkout->json('payment.callback_url');

        $this->assertStringContainsString('signature=', $callbackUrl);
        $this->assertStringContainsString('expires=', $callbackUrl);

        $this->callCallback(
            $callbackUrl,
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        )->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);
    }

    public function test_expired_callback_url_is_rejected_with_error_contract(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-expired', $host);

        $callbackUrl = preg_replace(
            '/expires=\d+/',
            'expires='.(now()->subMinutes(31)->timestamp),
            $checkout->json('payment.callback_url'),
        );

        $response = $this->callCallback(
            $callbackUrl,
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        );

        $response->assertStatus(403)
            ->assertJsonPath('code', 'SIGNATURE_INVALID')
            ->assertJsonPath('params.signature', 'invalid_or_expired')
            ->assertJsonStructure(['code', 'message', 'request_id', 'params']);

        $this->assertNotEmpty($response->json('request_id'));

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_tampered_callback_url_is_rejected_with_error_contract(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-tampered', $host);

        $callbackUrl = preg_replace(
            '/signature=[^&]+/',
            'signature=tampered',
            $checkout->json('payment.callback_url'),
        );

        $response = $this->callCallback(
            $callbackUrl,
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        );

        $response->assertStatus(403)
            ->assertJsonPath('code', 'SIGNATURE_INVALID')
            ->assertJsonPath('params.signature', 'invalid_or_expired');

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_callback_url_without_expires_is_rejected(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-no-expires', $host);

        // A valid *permanent* signed URL (no expires parameter) must still be
        // rejected: only temporary signed callback URLs are allowed.
        $originalAppUrl = config('app.url');
        config(['app.url' => 'http://'.$host]);

        try {
            $permanentUrl = URL::signedRoute('api.v1.payments.callback');
        } finally {
            config(['app.url' => $originalAppUrl]);
        }

        $response = $this->callCallback(
            $permanentUrl,
            $checkout->json('payment.callback_payload'),
            $checkout->json('payment.callback_signature'),
            $this->apiKeys[$tenant->id],
        );

        $response->assertStatus(403)
            ->assertJsonPath('code', 'SIGNATURE_INVALID')
            ->assertJsonPath('params.expires', 'required');

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_malformed_json_is_rejected_with_error_contract_and_no_leak(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-malformed', $host);

        $rawPayload = 'not-json{broken';
        $signature = 'invalid-signature';

        $response = $this->callCallback(
            $checkout->json('payment.callback_url'),
            $rawPayload,
            $signature,
            $this->apiKeys[$tenant->id],
        );

        $response->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('params.payload', 'invalid_json')
            ->assertJsonStructure(['code', 'message', 'request_id', 'params']);

        $this->assertNotEmpty($response->json('request_id'));

        $this->assertNoSensitiveData($response, $rawPayload, $signature);
        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_non_object_json_is_rejected(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-non-object', $host);

        foreach (['[1,2,3]', '"just a string"', '42'] as $payload) {
            $this->callCallback(
                $checkout->json('payment.callback_url'),
                $payload,
                'invalid-signature',
                $this->apiKeys[$tenant->id],
            )->assertStatus(422)
                ->assertJsonPath('code', 'VALIDATION_ERROR')
                ->assertJsonPath('params.payload', 'invalid_json');
        }

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_missing_required_fields_are_rejected_with_error_contract(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-missing', $host);

        foreach (['provider_payment_id', 'amount', 'currency'] as $field) {
            [$payload, $signature] = $this->signedPayload(
                $checkout->json('payment.callback_payload'),
                fn (array $data) => $this->withoutKey($data, $field),
            );

            $this->callCallback(
                $checkout->json('payment.callback_url'),
                $payload,
                $signature,
                $this->apiKeys[$tenant->id],
            )->assertStatus(422)
                ->assertJsonPath('code', 'VALIDATION_ERROR')
                ->assertJsonPath('params.'.$field, 'required');
        }

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_invalid_field_types_are_rejected_with_error_contract(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-types', $host);

        $cases = [
            'provider_payment_id' => '',
            'provider_payment_id' => 123,
            'amount' => 'not-a-number',
            'amount' => [],
            'currency' => 123,
            'currency' => '',
        ];

        foreach ($cases as $field => $value) {
            [$payload, $signature] = $this->signedPayload(
                $checkout->json('payment.callback_payload'),
                fn (array $data) => $this->withKey($data, $field, $value),
            );

            $this->callCallback(
                $checkout->json('payment.callback_url'),
                $payload,
                $signature,
                $this->apiKeys[$tenant->id],
            )->assertStatus(422)
                ->assertJsonPath('code', 'VALIDATION_ERROR')
                ->assertJsonPath('params.'.$field, 'invalid');
        }

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_invalid_hmac_signature_is_rejected_with_error_contract(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-bad-hmac', $host);

        $response = $this->callCallback(
            $checkout->json('payment.callback_url'),
            $checkout->json('payment.callback_payload'),
            'forged-signature',
            $this->apiKeys[$tenant->id],
        );

        $response->assertStatus(403)
            ->assertJsonPath('code', 'PAYMENT_CALLBACK_ERROR')
            ->assertJsonPath('params.signature', 'invalid');

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_error_responses_never_leak_payload_secrets_or_pii(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-leak', $host);

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');
        $customerEmail = 'ali@example.test';

        // 1. Malformed JSON.
        $this->assertNoSensitiveData(
            $this->callCallback($callbackUrl, 'not-json', 'x', $this->apiKeys[$tenant->id]),
            'not-json',
            'x',
            [config('app.key'), $customerEmail],
        );

        // 2. Missing required field with a valid HMAC.
        [$payload, $signature] = $this->signedPayload(
            $callbackPayload,
            fn (array $data) => $this->withoutKey($data, 'currency'),
        );
        $this->assertNoSensitiveData(
            $this->callCallback($callbackUrl, $payload, $signature, $this->apiKeys[$tenant->id]),
            $payload,
            $signature,
            [config('app.key'), $customerEmail],
        );

        // 3. Invalid HMAC signature.
        $this->assertNoSensitiveData(
            $this->callCallback($callbackUrl, $callbackPayload, 'forged', $this->apiKeys[$tenant->id]),
            $callbackPayload,
            'forged',
            [config('app.key'), $customerEmail],
        );

        // 4. Tampered URL (signed middleware 403).
        $tamperedUrl = preg_replace('/signature=[^&]+/', 'signature=tampered', $callbackUrl);
        $this->assertNoSensitiveData(
            $this->callCallback($tamperedUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id]),
            $callbackPayload,
            $callbackSignature,
            [config('app.key'), $customerEmail],
        );

        $this->assertPaymentUnchanged($checkout->json('order.id'));
    }

    public function test_invalid_callbacks_do_not_block_the_real_callback(): void
    {
        [$tenant, $variant] = $this->createProductWithStock();
        $host = $this->tenantHosts[$tenant->id];

        $checkout = $this->checkout($variant->id, 'contract-recover', $host);

        $callbackUrl = $checkout->json('payment.callback_url');
        $callbackPayload = $checkout->json('payment.callback_payload');
        $callbackSignature = $checkout->json('payment.callback_signature');

        // A batch of invalid requests.
        $this->callCallback($callbackUrl, 'not-json', 'x', $this->apiKeys[$tenant->id])->assertStatus(422);
        $this->callCallback($callbackUrl, $callbackPayload, 'forged', $this->apiKeys[$tenant->id])->assertStatus(403);

        [$payload, $signature] = $this->signedPayload($callbackPayload, fn (array $data) => $this->withoutKey($data, 'amount'));
        $this->callCallback($callbackUrl, $payload, $signature, $this->apiKeys[$tenant->id])->assertStatus(422);

        // The real callback still succeeds afterwards.
        $this->callCallback($callbackUrl, $callbackPayload, $callbackSignature, $this->apiKeys[$tenant->id])
            ->assertOk()
            ->assertJson(['status' => 'processed']);

        $this->assertDatabaseHas('orders', [
            'id' => $checkout->json('order.id'),
            'status' => OrderStatus::Paid->value,
        ]);

        $this->assertDatabaseHas('payments', [
            'order_id' => $checkout->json('order.id'),
            'status' => PaymentStatus::Succeeded->value,
        ]);
    }

    private function withoutKey(array $data, string $key): array
    {
        unset($data[$key]);

        return $data;
    }

    private function withKey(array $data, string $key, mixed $value): array
    {
        $data[$key] = $value;

        return $data;
    }
}
