<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('invoice_item_component_id')->nullable()->constrained('invoice_item_components')->cascadeOnDelete();
            $table->foreignId('supply_order_id')->nullable()->constrained('supply_orders')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('issued_quantity')->default(0);
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->index(['invoice_id', 'product_id']);
            $table->index(['supply_order_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
