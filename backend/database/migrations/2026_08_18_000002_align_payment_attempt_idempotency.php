<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Option A: PaymentAttempt is a full attempt history. A payment may have
     * several attempt rows (failed provider attempts, retries, the final
     * settlement), so the unique index on payment_id added for T-513D is
     * removed.
     *
     * Duplicate delivery of the same callback event is prevented instead by a
     * deterministic callback_key: the SHA-256 fingerprint of the signed
     * callback payload. Redelivering the same callback produces the same key,
     * and the unique index rejects a second row. Existing rows keep a NULL
     * callback_key (NULLs never collide), so the index is safe on existing
     * data.
     */
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique(['payment_id']);
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('callback_key', 64)->nullable();
            $table->unique('callback_key');
        });
    }

    /**
     * Safe rollback policy:
     *
     * - Precondition: unique(payment_id) can only be restored when no payment
     *   has more than one attempt row. Option A history (multiple attempts per
     *   payment) makes that index impossible to re-create.
     * - If history exists, the rollback FAILS with a clear error and the
     *   database is left untouched: no attempt row is deleted, merged,
     *   truncated or modified.
     * - If every payment has at most one attempt, callback_key is dropped and
     *   unique(payment_id) is restored; data is preserved.
     */
    public function down(): void
    {
        $paymentWithHistory = DB::selectOne(
            'select 1 as found from (select payment_id from payment_attempts group by payment_id having count(*) > 1) as multi limit 1'
        );

        if ($paymentWithHistory !== null) {
            throw new \RuntimeException(
                'Cannot roll back 2026_08_18_000002: at least one payment has multiple '.
                'payment attempts (Option A history). Restoring unique(payment_id) is '.
                'impossible without deleting history. Preserve the data and keep '.
                'callback_key instead.'
            );
        }

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique(['callback_key']);
            $table->dropColumn('callback_key');
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->unique('payment_id');
        });
    }
};
