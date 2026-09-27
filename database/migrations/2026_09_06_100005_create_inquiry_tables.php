<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('bundle_id')->nullable()->constrained('bundles')->nullOnDelete();

            $table->boolean('is_manual')->default(false);
            $table->string('request_code')->unique();

            $table->enum('status', ['supplier_assignment', 'pricing', 'review', 'approved', 'rejected', 'cancelled', 'expired'])->default('supplier_assignment');
            $table->timestamp('expires_at')->nullable();

            $table->string('currency', 3)->default('IRT');

            $table->nullableMorphs('requested_by');
            $table->text('notes')->nullable();

            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index(['bundle_id', 'status']);
            $table->index(['expires_at', 'status']);
        });

        Schema::create('inquiry_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();

            $table->enum('status', ['assigned', 'pricing_submitted', 'approved', 'rejected', 'expired'])->default('assigned');
            $table->boolean('is_primary')->default(false);

            $table->boolean('can_supply')->nullable();
            $table->decimal('offered_price', 14, 2)->nullable();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();
            $table->timestamp('price_ttl')->nullable();
            $table->text('not_suppliable_reason')->nullable();
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('rejection_reason_id')->nullable();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();

            $table->timestamp('submitted_at')->nullable();

            $table->timestamps();

            $table->unique(['inquiry_id', 'supplier_id']);
            $table->index(['supplier_id', 'status']);
        });

        Schema::create('lead_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inquiry_id')->constrained('inquiries')->cascadeOnDelete();
            $table->foreignId('inquiry_supplier_id')->nullable()->constrained('inquiry_suppliers')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->integer('max_quantity')->nullable();
            $table->integer('normal_days')->nullable();
            $table->integer('vip_days')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bundle_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('bundles')->cascadeOnDelete();
            $table->decimal('price', 14, 2);
            $table->string('currency', 3)->default('IRT');
            $table->jsonb('snapshot')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();

            $table->index(['bundle_id', 'created_at']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('bundle_price_history');
        Schema::dropIfExists('lead_times');
        Schema::dropIfExists('inquiry_suppliers');
        Schema::dropIfExists('inquiries');
    }
};
