<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rename approval_requests.origin_unit_id to department_id.
     *
     * The original create migration was edited to emit department_id directly,
     * so this only runs on environments that already applied the old column.
     */
    public function up(): void
    {
        Schema::whenTableHasColumn('approval_requests', 'origin_unit_id', function () {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->renameColumn('origin_unit_id', 'department_id');
            });
        });
    }

    public function down(): void
    {
        Schema::whenTableHasColumn('approval_requests', 'department_id', function () {
            Schema::table('approval_requests', function (Blueprint $table) {
                $table->renameColumn('department_id', 'origin_unit_id');
            });
        });
    }
};
