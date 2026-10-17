<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('customer_user_id')->nullable()->constrained('customer_user')->nullOnDelete();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn([
                'organization_name',
                'industry',
                'organizational_unit',
                'organizational_position',
                'full_name',
                'phone',
                'email',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('full_name')->nullable();
            $table->string('organization_name')->nullable();
            $table->string('organizational_unit')->nullable();
            $table->string('organizational_position')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('industry')->nullable();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_user_id');
        });
    }
};
