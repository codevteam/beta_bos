<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrity_signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('version');
            $table->string('digest');  // SHA-256 hex
            $table->string('algorithm', 32)->default('ed25519');
            $table->string('key_id');  // identifier of the signing key
            $table->text('signature'); // base64-encoded Ed25519 signature
            $table->timestamp('signed_at')->useCurrent();

            $table->index(['subject_type', 'subject_id', 'version']);
            $table->index(['tenant_id', 'signed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrity_signatures');
    }
};
