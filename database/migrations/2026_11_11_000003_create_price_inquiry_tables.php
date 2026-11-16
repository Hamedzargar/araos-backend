<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_inquiry_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->text('description');
            $table->string('status')->default('pending');
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['product_id', 'status', 'expires_at']);
        });

        Schema::create('price_inquiry_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_inquiry_request_id')
                ->constrained('price_inquiry_requests')
                ->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->decimal('price', 18, 2)->nullable();
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['price_inquiry_request_id', 'supplier_id']);
        });

        Schema::create('product_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('price', 18, 2);
            $table->string('source');
            $table->timestamp('recorded_at');
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_price_history');
        Schema::dropIfExists('price_inquiry_quotes');
        Schema::dropIfExists('price_inquiry_requests');
    }
};
