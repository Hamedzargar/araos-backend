<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            // A supply order is per product (one component).
            $table->foreignId('invoice_item_component_id')->nullable()->after('invoice_id')
                ->constrained('invoice_item_components')->nullOnDelete();
            $table->timestamp('supplier_accepted_at')->nullable()->after('delivered_at');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_item_component_id');
            $table->dropColumn('supplier_accepted_at');
        });
    }
};
