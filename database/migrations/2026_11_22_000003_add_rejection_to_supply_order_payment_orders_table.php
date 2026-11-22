<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->foreignId('rejection_reason_id')->nullable()->after('supplier_approved_by')
                ->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable()->after('rejection_reason_id');
            $table->text('rejection_notes')->nullable()->after('rejection_reason_title');
            $table->timestamp('rejected_at')->nullable()->after('rejection_notes');
            $table->foreignId('rejected_by')->nullable()->after('rejected_at')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejected_by');
            $table->dropColumn(['rejected_at', 'rejection_notes', 'rejection_reason_title']);
            $table->dropConstrainedForeignId('rejection_reason_id');
        });
    }
};
