<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inquiries are product-scoped now (one open inquiry per product, reused
     * across bundles), so a single bundle_id is meaningless. The bundle→inquiry
     * relationship is derived from bundle_bom_items.product_id instead.
     */
    public function up(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->dropForeign(['bundle_id']);
            $table->dropIndex(['bundle_id', 'status']);
            $table->dropColumn('bundle_id');
        });
    }

    public function down(): void
    {
        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('bundle_id')->nullable()->after('product_id')
                ->constrained('bundles')->nullOnDelete();
            $table->index(['bundle_id', 'status']);
        });
    }
};
