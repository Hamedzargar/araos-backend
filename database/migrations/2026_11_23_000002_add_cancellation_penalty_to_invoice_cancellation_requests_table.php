<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_cancellation_requests', function (Blueprint $table) {
            $table->decimal('cancellation_penalty', 18, 2)->nullable()->after('rejection_notes');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_cancellation_requests', function (Blueprint $table) {
            $table->dropColumn('cancellation_penalty');
        });
    }
};
