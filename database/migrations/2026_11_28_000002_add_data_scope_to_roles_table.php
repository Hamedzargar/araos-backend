<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('data_scope')->default('all')->after('description');
        });

        // Backfill the default roles.
        DB::table('roles')->whereIn('name', ['specialist', 'member'])->update(['data_scope' => 'own']);
        DB::table('roles')->where('name', 'viewer')->update(['data_scope' => 'read']);
        DB::table('roles')->whereIn('name', ['manager', 'super-admin'])->update(['data_scope' => 'all']);
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('data_scope');
        });
    }
};
