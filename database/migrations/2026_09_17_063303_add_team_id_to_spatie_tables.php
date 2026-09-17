<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The core migration now creates team_id as nullable with a unique index
     * (not part of the primary key), so global roles (team_id = null) work.
     * This migration is kept as a safety net for environments where the
     * Spatie tables were created before teams were enabled.
     */
    public function up(): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');
        $teamForeignKey = $columnNames['team_foreign_key'] ?? 'team_id';

        // Ensure team_id exists and is nullable in roles table
        Schema::table($tableNames['roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['roles'], $teamForeignKey)) {
                $table->unsignedBigInteger($teamForeignKey)->nullable()->after('id');
                $table->index($teamForeignKey, 'roles_team_foreign_key_index');
            }
        });

        // Ensure team_id exists and is nullable in model_has_roles table
        Schema::table($tableNames['model_has_roles'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['model_has_roles'], $teamForeignKey)) {
                $table->unsignedBigInteger($teamForeignKey)->nullable()->after('model_id');
                $table->index($teamForeignKey, 'model_has_roles_team_foreign_key_index');
            }
        });

        // Ensure team_id exists and is nullable in model_has_permissions table
        Schema::table($tableNames['model_has_permissions'], function (Blueprint $table) use ($teamForeignKey, $tableNames) {
            if (! Schema::hasColumn($tableNames['model_has_permissions'], $teamForeignKey)) {
                $table->unsignedBigInteger($teamForeignKey)->nullable()->after('model_id');
                $table->index($teamForeignKey, 'model_has_permissions_team_foreign_key_index');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op: the core migration owns these columns.
    }
};