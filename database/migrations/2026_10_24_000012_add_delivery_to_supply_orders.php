<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            // Material ready date = ordered_at + the supplier's lead time.
            $table->date('expected_date')->nullable()->after('supplier_accepted_at');
            // Set by the scheduled check when today > expected_date.
            $table->boolean('is_overdue')->default(false)->after('expected_date');
        });

        // Delivered to warehouse.
        Schema::create('supply_order_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->date('delivered_date')->nullable();
            $table->string('deliverer_name')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        // Delay: the supplier announces a new date.
        Schema::create('supply_order_delays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->foreignId('reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('reason_title')->nullable();
            $table->text('description')->nullable();
            $table->date('announced_date')->nullable();
            $table->date('system_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_order_delays');
        Schema::dropIfExists('supply_order_deliveries');

        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropColumn(['expected_date', 'is_overdue']);
        });
    }
};
