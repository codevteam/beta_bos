<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * At most one payment attempt may exist per payment. A concurrent
     * duplicate payment callback that passes its own status re-check is
     * rejected here deterministically, so it can never create a second
     * attempt, notification or order state history row.
     */
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->unique('payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropUnique(['payment_id']);
        });
    }
};
