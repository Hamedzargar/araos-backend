<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('production_scrap_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_batch_id')->constrained('production_batches')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('replacement_batch_id')->nullable()->constrained('production_batches')->nullOnDelete();
            $table->string('status')->default('pending');
            $table->unsignedInteger('affected_units')->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('production_batch_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('production_scrap_requests');
    }
};
