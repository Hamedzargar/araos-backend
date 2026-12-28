<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'sla_expired_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->timestamp('sla_expired_at')->nullable()->after('entered_stage_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'sla_expired_at')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('sla_expired_at');
            });
        }
    }
};
