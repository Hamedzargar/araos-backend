<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * sady: ثبت بررسی مغایرت اطلاعات Funnel 3 توسط تیم لید مارکتینگ
     * (تأیید/رد + کاربر و زمان + زمان اصلاح اطلاعات مشتری).
     */
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'information_discrepancy_status')) {
                $table->string('information_discrepancy_status')->nullable();
            }
            if (! Schema::hasColumn('leads', 'information_discrepancy_reviewed_at')) {
                $table->timestamp('information_discrepancy_reviewed_at')->nullable();
            }
            if (! Schema::hasColumn('leads', 'information_discrepancy_reviewed_by')) {
                $table->foreignId('information_discrepancy_reviewed_by')
                    ->nullable()
                    ->constrained('admins')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('leads', 'information_discrepancy_corrected_at')) {
                $table->timestamp('information_discrepancy_corrected_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (Schema::hasColumn('leads', 'information_discrepancy_reviewed_by')) {
                $table->dropConstrainedForeignId('information_discrepancy_reviewed_by');
            }
            foreach ([
                'information_discrepancy_status',
                'information_discrepancy_reviewed_at',
                'information_discrepancy_corrected_at',
            ] as $column) {
                if (Schema::hasColumn('leads', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
