<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Missing / scrap, polymorphic: production_batch | supply_order.
        Schema::create('scraps', function (Blueprint $table) {
            $table->id();
            $table->nullableMorphs('source');
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('production_units')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('type'); // missing | scrap
            $table->string('location')->nullable(); // warehouse_delivery | warehouse_receipt | production_line
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scraps');
    }
};
