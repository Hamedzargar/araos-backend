<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sady: منبع ورود لید به استخر سرد (sales = از Funnel 3 به بعد، marketing = مراحل مارکتینگ).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'cold_pool_source')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('cold_pool_source')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'cold_pool_source')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('cold_pool_source');
            });
        }
    }
};
