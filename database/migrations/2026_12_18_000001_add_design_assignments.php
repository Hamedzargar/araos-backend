<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_item_components', function (Blueprint $table) {
            $table->foreignId('assigned_admin_id')
                ->nullable()
                ->constrained('admins')
                ->nullOnDelete();
        });

        Schema::table('design_final_briefs', function (Blueprint $table) {
            $table->foreignId('assigned_admin_id')
                ->nullable()
                ->constrained('admins')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('design_final_briefs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_admin_id');
        });

        Schema::table('invoice_item_components', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_admin_id');
        });
    }
};
