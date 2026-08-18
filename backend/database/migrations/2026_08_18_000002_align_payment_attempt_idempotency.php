<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique(['callback_key']);
            $table->dropColumn('callback_key');
        });

        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->unique('payment_id');
        });
    }
};
