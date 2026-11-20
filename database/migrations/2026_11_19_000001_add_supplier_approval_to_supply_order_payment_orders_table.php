<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->timestamp('supplier_approved_at')->nullable()->after('paid_at');
            $table->foreignId('supplier_approved_by')->nullable()->after('supplier_approved_at')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_approved_by');
            $table->dropColumn('supplier_approved_at');
        });
    }
};
