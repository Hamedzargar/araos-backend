<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->foreignId('supplier_credit_id')->nullable()->after('supply_order_request_id')
                ->constrained('supplier_credits')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_credit_id');
        });
    }
};
