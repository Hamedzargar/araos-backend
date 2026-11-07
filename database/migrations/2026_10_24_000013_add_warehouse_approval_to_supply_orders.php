<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            // accepted | accepted_with_issues | rejected
            $table->string('warehouse_status')->nullable()->after('is_overdue');
            $table->unsignedInteger('accepted_quantity')->default(0)->after('warehouse_status');
            $table->unsignedInteger('missing_quantity')->default(0)->after('accepted_quantity');
            $table->unsignedInteger('damaged_quantity')->default(0)->after('missing_quantity');
            $table->foreignId('warehouse_approved_by')->nullable()->after('damaged_quantity')
                ->constrained('admins')->nullOnDelete();
            $table->timestamp('warehouse_approved_at')->nullable()->after('warehouse_approved_by');
            // Buffer deadline after which the team must decide (re-source / split).
            $table->timestamp('decide_after')->nullable()->after('warehouse_approved_at');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_approved_by');
            $table->dropColumn([
                'warehouse_status', 'accepted_quantity', 'missing_quantity',
                'damaged_quantity', 'warehouse_approved_at', 'decide_after',
            ]);
        });
    }
};
