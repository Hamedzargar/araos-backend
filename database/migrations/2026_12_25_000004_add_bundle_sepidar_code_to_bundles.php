<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bundles', function (Blueprint $table) {
            $table->string('bundle_sepidar_code')->nullable()->unique()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('bundles', function (Blueprint $table) {
            $table->dropUnique(['bundle_sepidar_code']);
            $table->dropColumn('bundle_sepidar_code');
        });
    }
};
