<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->foreignId('parent_supply_order_id')->nullable()->after('id')
                ->constrained('supply_orders')->nullOnDelete();
            $table->boolean('is_delayed')->default(false)->after('parent_supply_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_supply_order_id');
            $table->dropColumn('is_delayed');
        });
    }
};
