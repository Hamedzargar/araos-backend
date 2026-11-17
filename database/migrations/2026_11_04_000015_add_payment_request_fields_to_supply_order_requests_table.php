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
            $table->decimal('system_amount', 18, 2)->nullable()->after('requested_amount');
            $table->string('approval_mode')->nullable()->after('status');
            $table->foreignId('created_by')->nullable()->after('approved_at')
                ->constrained('admins')->nullOnDelete();
        });

        // One automatic (no-finance-gate) request per supply order.
        DB::statement("CREATE UNIQUE INDEX supply_order_requests_automatic_unique ON supply_order_requests (supply_order_id) WHERE approval_mode = 'automatic'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS supply_order_requests_automatic_unique');

        Schema::table('supply_order_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['system_amount', 'approval_mode']);
        });
    }
};
