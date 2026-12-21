<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->renameColumn('supplier_marketer_id', 'assigned_admin_id');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('is_printed_only')->default(false)->after('is_profile_completed');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('is_printed_only');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->renameColumn('assigned_admin_id', 'supplier_marketer_id');
        });
    }
};
