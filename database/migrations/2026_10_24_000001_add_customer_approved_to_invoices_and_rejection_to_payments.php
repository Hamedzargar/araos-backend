<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Customer approval is a flag (set by the sales SLA upload), not a status.
            $table->boolean('customer_approved')->default(false)->after('status');
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignId('rejection_reason_id')->nullable()->after('status')->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable()->after('rejection_reason_id');
            $table->text('rejection_notes')->nullable()->after('rejection_reason_title');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejection_reason_id');
            $table->dropColumn(['rejection_reason_title', 'rejection_notes']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('customer_approved');
        });
    }
};
