<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouses', function (Blueprint $table) {
            $table->string('address')->nullable()->after('name');
        });

        Schema::create('warehouse_admin', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('admin_id')->constrained('admins')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['warehouse_id', 'admin_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouse_admin');

        Schema::table('warehouses', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
