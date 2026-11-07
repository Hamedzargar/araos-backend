<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->foreignId('stop_reason_id')->nullable()->after('stop_reason')
                ->constrained('rejection_reasons')->nullOnDelete();
            $table->string('stop_reason_title')->nullable()->after('stop_reason_id');
            $table->text('stop_notes')->nullable()->after('stop_reason_title');
            $table->foreignId('stopped_by')->nullable()->after('stop_notes')
                ->constrained('admins')->nullOnDelete();
            $table->timestamp('referred_at')->nullable()->after('stopped_by');
            $table->foreignId('referred_to')->nullable()->after('referred_at')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stop_reason_id');
            $table->dropConstrainedForeignId('stopped_by');
            $table->dropConstrainedForeignId('referred_to');
            $table->dropColumn(['stop_reason_title', 'stop_notes', 'referred_at']);
        });
    }
};
