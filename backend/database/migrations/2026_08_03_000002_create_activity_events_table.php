<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('name');  // versioned event name, e.g. "order.placed.v1"
            $table->timestamp('occurred_at')->useCurrent();
            $table->json('metadata_json')->nullable();
            $table->uuid('request_id')->nullable()->index();
            $table->string('previous_hash', 64)->nullable(); // SHA-256 of previous record per tenant

            $table->index(['tenant_id', 'name', 'occurred_at']);
            $table->index(['tenant_id', 'customer_id']);
            $table->index(['tenant_id', 'actor_type', 'actor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_events');
    }
};
