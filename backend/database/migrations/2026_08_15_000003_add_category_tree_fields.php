<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->constrained('categories')->cascadeOnDelete();
            $table->string('path')->nullable();
            $table->index(['tenant_id', 'parent_id']);
            $table->index(['tenant_id', 'path']);
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'path']);
            $table->dropIndex(['tenant_id', 'parent_id']);
            $table->dropForeign(['parent_id']);
            $table->dropColumn(['parent_id', 'path']);
        });
    }
};
