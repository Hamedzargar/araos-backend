<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('supplier_sepidar_code')->nullable()->after('supplier_name');
            $table->unique('supplier_sepidar_code');
        });
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropUnique(['supplier_sepidar_code']);
            $table->dropColumn('supplier_sepidar_code');
        });
    }
};
