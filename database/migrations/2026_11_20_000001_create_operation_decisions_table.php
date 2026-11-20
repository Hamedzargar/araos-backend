<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operation_decisions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();

            // The control event that triggered the decision: a supply order
            // (control-1) or a production batch (control-2/3).
            $table->string('source_type');
            $table->unsignedBigInteger('source_id');

            // supply | warehouse | production
            $table->string('delay_cause');

            // The delayed quantity that needs to be re-supplied / re-produced.
            $table->unsignedInteger('delayed_quantity')->default(0);

            // same | new | none
            $table->string('supply_decision')->default('none');

            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('production_slot_id')->nullable()->constrained('production_slots')->nullOnDelete();

            $table->foreignId('delayed_supply_order_id')->nullable()->constrained('supply_orders')->nullOnDelete();
            $table->foreignId('delayed_batch_id')->nullable()->constrained('production_batches')->nullOnDelete();

            $table->text('notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();

            $table->timestamps();

            $table->index(['source_type', 'source_id']);
            $table->index('invoice_id');
        });

        Schema::create('operation_decision_supply_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_decision_id')->constrained('operation_decisions')->cascadeOnDelete();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['operation_decision_id', 'supply_order_id'], 'ods_order_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_decision_supply_order');
        Schema::dropIfExists('operation_decisions');
    }
};
