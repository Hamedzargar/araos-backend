<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_order_payment_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->foreignId('supply_order_request_id')->constrained('supply_order_requests')->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->date('due_date')->nullable();
            $table->string('method')->nullable();
            $table->string('status')->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('reference')->nullable();
            $table->json('bank_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index(['supply_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_order_payment_orders');
    }
};
