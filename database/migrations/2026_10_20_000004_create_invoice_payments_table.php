<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();

            // advance | settlement
            $table->string('role');
            // cash | bank_transfer | check
            $table->string('method');
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('status')->default('pending');
            $table->date('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();

            // Check-specific
            $table->string('check_number')->nullable();
            $table->date('check_due_date')->nullable();
            $table->string('bank_name')->nullable();

            // Bank-transfer specific
            $table->string('transfer_reference')->nullable();
            $table->foreignId('receipt_media_id')->nullable()->constrained('media')->nullOnDelete();

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_payments');
    }
};
