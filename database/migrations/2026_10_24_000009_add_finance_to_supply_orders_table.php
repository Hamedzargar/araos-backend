<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            // Settlement & credit (تسویه و اعتبار)
            $table->string('settlement_method')->nullable(); // cash | credit
            $table->string('invoice_type')->nullable(); // official | unofficial
            $table->decimal('net_total', 18, 2)->nullable();
            $table->decimal('tax_amount', 18, 2)->nullable();
            $table->decimal('final_amount', 18, 2)->nullable();
            $table->decimal('requested_amount', 18, 2)->nullable();

            // Payment execution
            $table->string('payment_execution')->nullable(); // bank_transfer | check
            $table->string('bank_account')->nullable();
            $table->string('check_beneficiary')->nullable();
            $table->string('check_national_id')->nullable();
            $table->date('check_due_date')->nullable();
            $table->string('check_description')->nullable();

            // Purchase invoice upload
            $table->foreignId('invoice_media_id')->nullable()->constrained('media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invoice_media_id');
            $table->dropColumn([
                'settlement_method', 'invoice_type', 'net_total', 'tax_amount',
                'final_amount', 'requested_amount', 'payment_execution', 'bank_account',
                'check_beneficiary', 'check_national_id', 'check_due_date', 'check_description',
            ]);
        });
    }
};
