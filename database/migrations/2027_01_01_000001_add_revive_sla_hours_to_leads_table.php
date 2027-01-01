<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hours to apply to the next assignment created for a revived lead.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('leads', 'revive_sla_hours')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->unsignedInteger('revive_sla_hours')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'revive_sla_hours')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('revive_sla_hours');
            });
        }
    }
};
