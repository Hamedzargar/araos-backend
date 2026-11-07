<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->foreignId('completed_by')->nullable()->after('completed_at')
                ->constrained('admins')->nullOnDelete();
            $table->text('completion_notes')->nullable()->after('completed_by');
            $table->timestamp('delivered_to_delivery_at')->nullable()->after('completion_notes');
            $table->foreignId('delivered_to_delivery_by')->nullable()->after('delivered_to_delivery_at')
                ->constrained('admins')->nullOnDelete();
            $table->boolean('needs_reschedule')->default(false)->after('delivered_to_delivery_by');
        });
    }

    public function down(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('completed_by');
            $table->dropConstrainedForeignId('delivered_to_delivery_by');
            $table->dropColumn(['completion_notes', 'delivered_to_delivery_at', 'needs_reschedule']);
        });
    }
};
