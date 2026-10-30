<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('sla_media_id')->nullable()->after('customer_approved')->constrained('media')->nullOnDelete();
            $table->timestamp('sla_uploaded_at')->nullable()->after('sla_media_id');

            // Cancellation reason (mirrors customers/leads).
            $table->foreignId('rejection_reason_id')->nullable()->after('sla_uploaded_at')->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable()->after('rejection_reason_id');
            $table->text('rejection_notes')->nullable()->after('rejection_reason_title');
        });

        Schema::create('customer_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->decimal('balance', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_wallet_id')->constrained('customer_wallets')->cascadeOnDelete();
            $table->string('type'); // credit | debit
            $table->decimal('amount', 18, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['reference_type', 'reference_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('customer_wallets');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sla_media_id');
            $table->dropConstrainedForeignId('rejection_reason_id');
            $table->dropColumn(['sla_uploaded_at', 'rejection_reason_title', 'rejection_notes']);
        });
    }
};
