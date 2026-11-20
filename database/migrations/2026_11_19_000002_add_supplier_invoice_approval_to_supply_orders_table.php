<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->timestamp('supplier_invoice_approved_at')->nullable()->after('invoice_media_id');
            $table->foreignId('supplier_invoice_approved_by')->nullable()->after('supplier_invoice_approved_at')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_invoice_approved_by');
            $table->dropColumn('supplier_invoice_approved_at');
        });
    }
};
