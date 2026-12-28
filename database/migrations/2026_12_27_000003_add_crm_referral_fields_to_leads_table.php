<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('crm_referred_at')->nullable()->after('second_lead_evaluated_at');
            $table->foreignId('crm_specialist_id')
                ->nullable()
                ->after('crm_referred_at')
                ->constrained('admins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('crm_specialist_id');
            $table->dropColumn('crm_referred_at');
        });
    }
};
