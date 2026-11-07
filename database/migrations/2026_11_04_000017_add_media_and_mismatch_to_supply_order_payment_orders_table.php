<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->foreignId('receipt_media_id')->nullable()->after('method')
                ->constrained('media')->nullOnDelete();
            $table->foreignId('cheque_media_id')->nullable()->after('receipt_media_id')
                ->constrained('media')->nullOnDelete();
            $table->string('mismatch_type')->nullable()->after('notes');
            $table->boolean('mismatch_acknowledged')->default(false)->after('mismatch_type');
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('receipt_media_id');
            $table->dropConstrainedForeignId('cheque_media_id');
            $table->dropColumn(['mismatch_type', 'mismatch_acknowledged']);
        });
    }
};
