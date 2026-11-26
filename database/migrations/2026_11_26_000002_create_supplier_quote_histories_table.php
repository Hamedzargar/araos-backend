<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only snapshot of every supplier quote save (full quote, not just price).
     */
    public function up(): void
    {
        Schema::create('supplier_quote_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->nullable()->constrained('inquiries')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->boolean('can_supply')->nullable();
            $table->decimal('offered_price', 14, 2)->nullable();
            $table->decimal('offered_price_dollar', 14, 2)->nullable();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();
            $table->timestamp('price_ttl')->nullable();
            $table->text('notes')->nullable();
            $table->text('not_suppliable_reason')->nullable();
            $table->jsonb('lead_time_ranges')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['product_id', 'supplier_id', 'id']);
            $table->index('inquiry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_quote_histories');
    }
};
