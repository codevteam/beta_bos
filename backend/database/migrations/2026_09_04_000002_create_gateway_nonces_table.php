<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gateway_nonces', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('gateway_id')->constrained()->cascadeOnDelete();
            $table->string('nonce', 64);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway_id', 'nonce']);
            $table->index(['gateway_id', 'expires_at', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_nonces');
    }
};
