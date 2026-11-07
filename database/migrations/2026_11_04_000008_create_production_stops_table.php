<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_stops', function (Blueprint $table) {
            $table->id();
            $table->string('scope')->default('all');
            $table->foreignId('reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('reason_title')->nullable();
            $table->text('notes')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('stopped_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('resumed_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->foreignId('referred_to')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('resumed_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('started_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_stops');
    }
};
