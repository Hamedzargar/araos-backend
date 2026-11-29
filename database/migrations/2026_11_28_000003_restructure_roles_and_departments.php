<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->jsonb('modules')->nullable()->after('description');
        });

        if (Schema::hasColumn('roles', 'data_scope')) {
            Schema::table('roles', function (Blueprint $table) {
                $table->dropColumn('data_scope');
            });
        }

        Schema::create('department_admin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['department_id', 'admin_id']);
        });

        foreach (['products', 'bundles', 'inquiries'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'created_by')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['products', 'bundles', 'inquiries'] as $tableName) {
            if (Schema::hasColumn($tableName, 'created_by')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('created_by');
                });
            }
        }

        Schema::dropIfExists('department_admin');

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('modules');
        });
    }
};
