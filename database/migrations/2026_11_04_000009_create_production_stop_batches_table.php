<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stop_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_stop_id')->constrained('production_stops')->cascadeOnDelete();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->string('previous_status');
            $table->timestamp('resumed_at')->nullable();
            $table->timestamps();

            $table->unique(['production_stop_id', 'production_batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stop_batches');
    }
};
