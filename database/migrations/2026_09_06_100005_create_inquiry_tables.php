<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Inquiry + sourcing tables.
     *
     * - inquiries: variation-scoped workflow (one open inquiry per variation,
     *   reused across bundles). No bundle link, no time-based expiry — quote
     *   freshness is tracked by supplier_quotes.price_ttl.
     * - supplier_quotes: variation ↔ supplier quotes (history; a new row per
     *   submission) with their lead-time ranges.
     */
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();

            $table->boolean('is_manual')->default(false);
            $table->string('request_code')->unique();

            $table->enum('status', ['supplier_assignment', 'pricing', 'pending', 'review', 'approved', 'rejected', 'cancelled', 'expired'])->default('supplier_assignment');
            $table->string('currency', 3)->default('IRT');

            $table->decimal('sale_price_toman', 14, 2)->nullable();
            $table->decimal('sale_price_dollar', 14, 2)->nullable();
            $table->timestamp('sale_price_set_at')->nullable();
            $table->foreignId('sale_price_set_by')->nullable()->constrained('admins')->nullOnDelete();

            $table->nullableMorphs('requested_by');
            $table->text('notes')->nullable();

            $table->unsignedBigInteger('rejection_reason_id')->nullable();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();

            $table->timestamp('submitted_at')->nullable();

            // Set when the supply side changes (price or chosen supplier) and
            // cleared once the sale team updates the sale price.
            $table->boolean('need_sale_review')->default(false);

            $table->timestamps();

            $table->index(['product_id', 'status']);
            $table->index('status');
        });

        Schema::create('supplier_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();

            $table->boolean('can_supply')->nullable();
            $table->decimal('offered_price', 14, 2)->nullable();
            $table->decimal('offered_price_dollar', 14, 2)->nullable();
            $table->foreignId('unit_of_measure_id')->nullable()->constrained('unit_of_measures')->nullOnDelete();
            $table->timestamp('price_ttl')->nullable();
            $table->text('notes')->nullable();
            $table->text('not_suppliable_reason')->nullable();

            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();

            $table->timestamps();

            $table->unique(['product_id', 'supplier_id']);
            $table->index(['supplier_id', 'submitted_at']);
        });

        Schema::create('supplier_quote_lead_times', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_quote_id')->constrained('supplier_quotes')->cascadeOnDelete();
            $table->integer('max_quantity')->nullable();
            $table->integer('normal_days')->nullable();
            $table->integer('vip_days')->nullable();
            $table->timestamps();
        });

        Schema::create('bundle_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bundle_id')->constrained('bundles')->cascadeOnDelete();
            $table->decimal('price', 14, 2)->nullable();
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
            $table->jsonb('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'created_at'], 'notifications_notifiable_created_idx');
        });

        DB::statement('CREATE INDEX notifications_unread_partial ON notifications (notifiable_id) WHERE read_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('bundle_price_history');
        Schema::dropIfExists('supplier_quote_lead_times');
        Schema::dropIfExists('supplier_quotes');
        Schema::dropIfExists('inquiries');
    }
};
