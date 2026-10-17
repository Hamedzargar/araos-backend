<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('expert_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('route')->nullable();
            $table->string('date')->nullable();
            $table->string('time')->nullable();
            $table->string('status')->default('pending_decision');
            $table->unsignedTinyInteger('completion_percent')->default(0);
            $table->text('notes')->nullable();
            $table->string('no_show_reason')->nullable();
            $table->string('result')->nullable();
            $table->timestamps();

            $table->index(['status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_meetings');
    }
};
