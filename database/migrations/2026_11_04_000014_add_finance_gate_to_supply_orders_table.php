<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->boolean('requires_finance_approval')->nullable()->after('warehouse_status');
            $table->string('finance_status')->default('pending_requirement')->after('requires_finance_approval');
            $table->foreignId('finance_requirement_set_by')->nullable()->after('finance_status')
                ->constrained('admins')->nullOnDelete();
            $table->timestamp('finance_requirement_set_at')->nullable()->after('finance_requirement_set_by');
            $table->foreignId('finance_approved_by')->nullable()->after('finance_requirement_set_at')
                ->constrained('admins')->nullOnDelete();
            $table->timestamp('finance_approved_at')->nullable()->after('finance_approved_by');

            $table->index('finance_status');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finance_requirement_set_by');
            $table->dropConstrainedForeignId('finance_approved_by');
            $table->dropColumn([
                'requires_finance_approval',
                'finance_status',
                'finance_requirement_set_at',
                'finance_approved_at',
            ]);
        });
    }
};
