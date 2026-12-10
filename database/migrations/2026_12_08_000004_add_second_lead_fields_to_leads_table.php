<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('is_second_lead')->default(false)->after('is_correctable');
            $table->boolean('customer_locked')->default(false)->after('is_second_lead');
            $table->timestamp('second_lead_evaluated_at')->nullable()->after('customer_locked');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['is_second_lead', 'customer_locked', 'second_lead_evaluated_at']);
        });
    }
};
