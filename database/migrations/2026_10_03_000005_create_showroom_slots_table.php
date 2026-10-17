<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('showroom_slots', function (Blueprint $table) {
            $table->id();
            $table->string('date');            // Jalali YYYY/MM/DD
            $table->string('start_time');
            $table->string('end_time');
            $table->string('status')->default('available');
            $table->timestamps();

            $table->unique(['date', 'start_time']);
            $table->index(['date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_slots');
    }
};
