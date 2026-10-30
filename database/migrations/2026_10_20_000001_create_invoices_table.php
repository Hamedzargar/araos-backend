<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();

            // One lead and one pre-invoice code per invoice (one-time link).
            $table->foreignId('lead_id')->unique()->constrained('leads')->cascadeOnDelete();
            $table->string('pre_invoice_code')->unique();

            // Snapshots so the document never changes with the lead/customer.
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('customer_user_id')->nullable()->constrained('customer_user')->nullOnDelete();

            $table->string('status')->default('pre_invoice');

            // Delivery
            $table->string('delivery_method');
            $table->foreignId('delivery_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->string('delivery_mode');

            // Pricing / payment
            $table->string('sale_method');
            $table->string('payment_mode');
            $table->decimal('items_subtotal', 18, 2)->default(0);
            $table->decimal('vip_amount', 18, 2)->default(0);
            $table->decimal('sale_method_amount', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('advance_amount', 18, 2)->default(0);
            $table->decimal('remaining_amount', 18, 2)->default(0);

            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
