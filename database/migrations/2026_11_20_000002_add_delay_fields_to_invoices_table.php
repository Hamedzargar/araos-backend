<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('is_delayed')->default(false)->after('design_done');
            $table->date('delayed_delivery_date')->nullable()->after('is_delayed');
            // supply | warehouse | production
            $table->string('delay_cause')->nullable()->after('delayed_delivery_date');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['is_delayed', 'delayed_delivery_date', 'delay_cause']);
        });
    }
};
