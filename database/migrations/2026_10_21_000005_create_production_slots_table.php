<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_slots', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedTinyInteger('shift');
            $table->unsignedInteger('headcount');
            $table->string('status')->default('open');
            $table->unsignedInteger('total_capacity');
            $table->unsignedInteger('critical_capacity');
            $table->unsignedInteger('consumed_capacity')->default(0);
            $table->timestamps();

            $table->unique(['date', 'shift']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_slots');
    }
};
