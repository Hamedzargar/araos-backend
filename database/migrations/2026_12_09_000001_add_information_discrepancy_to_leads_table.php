<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('information_discrepancy')->default(false)->after('not_interested_notes');
            $table->text('information_discrepancy_notes')->nullable()->after('information_discrepancy');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['information_discrepancy', 'information_discrepancy_notes']);
        });
    }
};
