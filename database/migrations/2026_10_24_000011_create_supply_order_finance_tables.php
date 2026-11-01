<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Supplier request: upload the purchase invoice + state the amount (one action).
        Schema::create('supply_order_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->foreignId('invoice_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->decimal('document_amount', 18, 2)->nullable();
            $table->decimal('requested_amount', 18, 2)->nullable();
            $table->string('status')->default('pending'); // pending | approved | rejected
            $table->json('bank_snapshot')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['supply_order_id', 'status']);
        });

        // Finance payments to the supplier (ledger; finance decides the amount).
        Schema::create('supply_order_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('method')->nullable(); // cash | bank_transfer | check
            $table->timestamp('paid_at')->nullable();
            $table->string('reference')->nullable();
            $table->json('bank_snapshot')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        // Rejection log: which stage + state the supplier rejected at.
        Schema::create('supply_order_rejections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();
            $table->string('stage_key');
            $table->string('stage_status');
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('supply_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_order_rejections');
        Schema::dropIfExists('supply_order_payments');
        Schema::dropIfExists('supply_order_requests');
    }
};
