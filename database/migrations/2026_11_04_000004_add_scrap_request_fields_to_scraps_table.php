<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scraps', function (Blueprint $table) {
            $table->foreignId('production_scrap_request_id')->nullable()->after('source_id')
                ->constrained('production_scrap_requests')->nullOnDelete();
            $table->foreignId('supply_order_id')->nullable()->after('production_scrap_request_id')
                ->constrained('supply_orders')->nullOnDelete();
            $table->string('status')->nullable()->after('type');
            $table->unsignedInteger('issued_quantity')->default(0)->after('quantity');
            $table->unsignedInteger('supply_quantity')->default(0)->after('issued_quantity');

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('scraps', function (Blueprint $table) {
            $table->dropConstrainedForeignId('production_scrap_request_id');
            $table->dropConstrainedForeignId('supply_order_id');
            $table->dropColumn(['status', 'issued_quantity', 'supply_quantity']);
        });
    }
};
