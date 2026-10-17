<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recurring weekly template (7 rows: 0 = Saturday … 6 = Friday).
        Schema::create('showroom_weekday_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('weekday')->unique();
            $table->boolean('is_open')->default(false);
            $table->string('start_time')->nullable();
            $table->string('end_time')->nullable();
            $table->timestamps();
        });

        // Dated exceptions layered over the weekly template.
        Schema::create('showroom_rules', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('start_date');                 // Jalali YYYY/MM/DD
            $table->string('end_date')->nullable();       // Jalali YYYY/MM/DD (inclusive)
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->string('start_time')->nullable();     // null = whole day
            $table->string('end_time')->nullable();
            $table->string('behavior');                   // open|closed|holiday|blocked
            $table->integer('priority')->default(0);      // higher wins
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('showroom_rules');
        Schema::dropIfExists('showroom_weekday_hours');
    }
};
