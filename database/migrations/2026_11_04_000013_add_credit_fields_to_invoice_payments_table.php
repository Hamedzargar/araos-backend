<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->string('source')->default('manual')->after('status');
            $table->foreignId('credit_id')->nullable()->after('source')
                ->constrained('credits')->nullOnDelete();

            $table->index('source');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_id');
            $table->dropColumn('source');
        });
    }
};
