<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            // Operations phase flags (parallel): materials received + design done.
            $table->boolean('supply_done')->default(false)->after('customer_approved');
            $table->boolean('design_done')->default(false)->after('supply_done');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['supply_done', 'design_done']);
        });
    }
};
