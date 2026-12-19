<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supply_order_requests', function (Blueprint $table) {
            $table->string('mismatch_type')->nullable()->after('system_amount');
        });

        DB::table('supply_order_requests')->orderBy('id')->chunkById(100, function ($requests) {
            foreach ($requests as $request) {
                $type = DB::table('supply_order_payment_orders')
                    ->where('supply_order_request_id', $request->id)
                    ->whereNotNull('mismatch_type')
                    ->orderBy('id')
                    ->value('mismatch_type');

                if ($type !== null) {
                    DB::table('supply_order_requests')
                        ->where('id', $request->id)
                        ->update(['mismatch_type' => $type]);
                }
            }
        });

        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->dropColumn(['mismatch_type', 'mismatch_acknowledged']);
        });
    }

    public function down(): void
    {
        Schema::table('supply_order_payment_orders', function (Blueprint $table) {
            $table->string('mismatch_type')->nullable();
            $table->boolean('mismatch_acknowledged')->default(false);
        });

        Schema::table('supply_order_requests', function (Blueprint $table) {
            $table->dropColumn('mismatch_type');
        });
    }
};
