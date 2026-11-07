<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->timestamp('started_at')->nullable()->after('production_line');
            $table->timestamp('completed_at')->nullable()->after('started_at');
            $table->timestamp('stopped_at')->nullable()->after('completed_at');
            $table->text('stop_reason')->nullable()->after('stopped_at');
        });
    }

    public function down(): void
    {
        Schema::table('production_batches', function (Blueprint $table) {
            $table->dropColumn(['started_at', 'completed_at', 'stopped_at', 'stop_reason']);
        });
    }
};
