<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            $table->foreignId('storage_endpoint_id')
                ->nullable()
                ->after('storage_driver')
                ->constrained('tenant_storage_endpoints')
                ->nullOnDelete();
            $table->string('object_id', 512)->nullable()->after('storage_key');
            $table->unsignedInteger('version')->default(1)->after('object_id');
            $table->text('signature')->nullable()->after('sha256');
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            $table->dropForeign(['storage_endpoint_id']);
            $table->dropColumn(['storage_endpoint_id', 'object_id', 'version', 'signature']);
        });
    }
};
