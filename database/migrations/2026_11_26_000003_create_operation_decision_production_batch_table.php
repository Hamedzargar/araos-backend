<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links an operation decision to every delayed batch created by the
     * auto-split (one batch per shift).
     */
    public function up(): void
    {
        Schema::create('operation_decision_production_batch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_decision_id')->constrained('operation_decisions')->cascadeOnDelete();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['operation_decision_id', 'production_batch_id'], 'op_decision_batch_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operation_decision_production_batch');
    }
};
