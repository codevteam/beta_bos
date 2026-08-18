<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Throwable;

class PaymentAttemptMigrationTest extends TestCase
{
    private string $connection = 'payment_migration_test';

    private string $databasePath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databasePath = tempnam(sys_get_temp_dir(), 'pamig').'.sqlite';

        config(['database.connections.'.$this->connection => [
            'driver' => 'sqlite',
            'database' => $this->databasePath,
        ]]);
    }

    protected function tearDown(): void
    {
        @unlink($this->databasePath);

        parent::tearDown();
    }

    /**
     * Apply the minimum migration chain that the payment attempt schema needs:
     * users and tenancy for the foreign keys, then the orders/payments tables
     * and the two idempotency migrations.
     */
    private function runPaymentMigrations(): void
    {
        foreach ([
            'database/migrations/0001_01_01_000000_create_users_table.php',
            'database/migrations/2026_07_30_000001_create_tenancy_tables.php',
            'database/migrations/2026_08_10_000001_create_orders_and_payments_tables.php',
            'database/migrations/2026_08_18_000001_add_unique_payment_attempt_per_payment.php',
            'database/migrations/2026_08_18_000002_align_payment_attempt_idempotency.php',
        ] as $path) {
            $this->assertSame(0, Artisan::call('migrate', [
                '--database' => $this->connection,
                '--path' => $path,
                '--force' => true,
            ]), 'Migration failed: '.$path);
        }
    }

    private function rollbackPaymentAlignment(): int
    {
        try {
            return Artisan::call('migrate:rollback', [
                '--database' => $this->connection,
                '--path' => 'database/migrations/2026_08_18_000002_align_payment_attempt_idempotency.php',
                '--force' => true,
            ]);
        } catch (Throwable) {
            return 1;
        }
    }

    private function seedPayment(): int
    {
        $tenantId = DB::connection($this->connection)->table('tenants')->insertGetId([
            'slug' => 'migration-test-'.uniqid(),
            'name' => 'Migration Test',
        ]);

        $orderId = DB::connection($this->connection)->table('orders')->insertGetId([
            'tenant_id' => $tenantId,
            'user_id' => null,
            'status' => 'pending_payment',
            'total_amount' => 1000,
            'currency' => 'IRR',
            'shipping_fee' => 0,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.test',
            'shipping_address' => json_encode(['city' => 'Tehran']),
        ]);

        return DB::connection($this->connection)->table('payments')->insertGetId([
            'tenant_id' => $tenantId,
            'order_id' => $orderId,
            'status' => 'pending',
            'amount' => 1000,
            'currency' => 'IRR',
            'provider_payment_id' => 'provider-'.uniqid(),
        ]);
    }

    private function insertAttempt(int $paymentId, ?string $callbackKey, string $status = 'failed'): void
    {
        DB::connection($this->connection)->table('payment_attempts')->insert([
            'payment_id' => $paymentId,
            'callback_key' => $callbackKey,
            'status' => $status,
            'provider_ref' => null,
            'provider_status' => $status === 'failed' ? 'declined' : null,
            'failure_reason' => $status === 'failed' ? 'Provider declined the transaction.' : null,
        ]);
    }

    private function indexList(): array
    {
        return array_column(
            DB::connection($this->connection)->select('PRAGMA index_list(payment_attempts)'),
            'name'
        );
    }

    public function test_migrations_apply_with_expected_schema(): void
    {
        $this->runPaymentMigrations();

        $this->assertTrue(Schema::connection($this->connection)->hasColumn('payment_attempts', 'callback_key'));
        $this->assertContains('payment_attempts_callback_key_unique', $this->indexList());
        $this->assertNotContains('payment_attempts_payment_id_unique', $this->indexList());
        $this->assertContains('payment_attempts_payment_id_index', $this->indexList());
    }

    public function test_multiple_attempt_rows_are_allowed_for_one_payment(): void
    {
        $this->runPaymentMigrations();
        $paymentId = $this->seedPayment();

        $this->insertAttempt($paymentId, null, 'failed');
        $this->insertAttempt($paymentId, hash('sha256', 'callback-a'), 'succeeded');
        $this->insertAttempt($paymentId, hash('sha256', 'callback-b'), 'succeeded');

        $this->assertSame(3, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());
    }

    public function test_callback_key_is_unique(): void
    {
        $this->runPaymentMigrations();
        $paymentId = $this->seedPayment();

        $key = hash('sha256', 'same-callback-event');

        $this->insertAttempt($paymentId, $key, 'succeeded');

        $rejected = false;

        try {
            $this->insertAttempt($paymentId, $key, 'succeeded');
        } catch (QueryException) {
            $rejected = true;
        }

        $this->assertTrue($rejected);
        $this->assertSame(1, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());
    }

    public function test_rollback_aborts_when_multiple_attempts_exist_and_preserves_data(): void
    {
        $this->runPaymentMigrations();
        $paymentId = $this->seedPayment();

        $this->insertAttempt($paymentId, hash('sha256', 'first'), 'failed');
        $this->insertAttempt($paymentId, hash('sha256', 'second'), 'succeeded');

        // Rollback must fail clearly (precondition: no multiple-attempt history).
        $this->assertNotSame(0, $this->rollbackPaymentAlignment());

        // The database must be untouched: schema, rows and migration state.
        $this->assertTrue(Schema::connection($this->connection)->hasColumn('payment_attempts', 'callback_key'));
        $this->assertContains('payment_attempts_callback_key_unique', $this->indexList());
        $this->assertNotContains('payment_attempts_payment_id_unique', $this->indexList());

        $this->assertSame(2, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());

        $this->assertSame(1, DB::connection($this->connection)
            ->table('migrations')
            ->where('migration', 'like', '%2026_08_18_000002_align_payment_attempt_idempotency%')
            ->count());
    }

    public function test_rollback_with_single_attempt_restores_unique_index_and_preserves_data(): void
    {
        $this->runPaymentMigrations();
        $paymentId = $this->seedPayment();

        $this->insertAttempt($paymentId, hash('sha256', 'only'), 'succeeded');

        $this->assertSame(0, $this->rollbackPaymentAlignment());

        $this->assertFalse(Schema::connection($this->connection)->hasColumn('payment_attempts', 'callback_key'));
        $this->assertContains('payment_attempts_payment_id_unique', $this->indexList());

        $attempt = DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->first();

        $this->assertNotNull($attempt);
        $this->assertSame('succeeded', $attempt->status);
        $this->assertSame(1, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());
    }

    public function test_reapply_after_rollback_restores_schema_and_preserves_data(): void
    {
        $this->runPaymentMigrations();
        $paymentId = $this->seedPayment();

        $this->insertAttempt($paymentId, hash('sha256', 'first'), 'succeeded');

        $this->assertSame(0, $this->rollbackPaymentAlignment());

        $this->assertSame(0, Artisan::call('migrate', [
            '--database' => $this->connection,
            '--path' => 'database/migrations/2026_08_18_000002_align_payment_attempt_idempotency.php',
            '--force' => true,
        ]));

        // Schema is back to Option A and the existing attempt row survived.
        $this->assertTrue(Schema::connection($this->connection)->hasColumn('payment_attempts', 'callback_key'));
        $this->assertContains('payment_attempts_callback_key_unique', $this->indexList());
        $this->assertNotContains('payment_attempts_payment_id_unique', $this->indexList());

        $this->assertSame(1, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());

        // Multiple attempts are allowed again.
        $this->insertAttempt($paymentId, hash('sha256', 'second'), 'succeeded');
        $this->assertSame(2, DB::connection($this->connection)
            ->table('payment_attempts')
            ->where('payment_id', $paymentId)
            ->count());
    }
}
