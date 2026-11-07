<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_units', function (Blueprint $table) {
            $table->timestamp('qc_passed_at')->nullable()->after('assembled_at');
            $table->foreignId('qc_passed_by')->nullable()->after('qc_passed_at')
                ->constrained('admins')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('production_units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('qc_passed_by');
            $table->dropColumn('qc_passed_at');
        });
    }
};
