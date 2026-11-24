<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->boolean('can_be_cancelled')->default(false)->after('is_delayed');
            $table->timestamp('cancellation_requested_at')->nullable()->after('can_be_cancelled');
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropColumn(['cancellation_requested_at', 'can_be_cancelled']);
        });
    }
};
