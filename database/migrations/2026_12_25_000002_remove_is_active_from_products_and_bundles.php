<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'is_archived']);
            $table->dropColumn('is_active');
            $table->index('is_archived');
        });

        Schema::table('bundles', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'is_archived']);
            $table->dropColumn('is_active');
            $table->index('is_archived');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['is_archived']);
            $table->boolean('is_active')->default(true);
            $table->index(['is_active', 'is_archived']);
        });

        Schema::table('bundles', function (Blueprint $table) {
            $table->dropIndex(['is_archived']);
            $table->boolean('is_active')->default(true);
            $table->index(['is_active', 'is_archived']);
        });
    }
};
