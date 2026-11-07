<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function down(): void
    {
        Schema::table('supply_order_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['system_amount', 'approval_mode']);
        });
    }
};
