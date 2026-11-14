<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_slot_id')->constrained('production_slots')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained('invoice_items')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('capacity_minutes');
            $table->string('source');
            $table->string('status')->default('waiting_for_warehouse_receipt');
            $table->unsignedTinyInteger('production_line')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('invoice_item_id');
        });

        Schema::create('production_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('required_quantity');
            $table->unsignedInteger('issued_quantity')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_batch_items');
        Schema::dropIfExists('production_batches');
    }
};
