<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supply_order_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supply_order_id')->constrained('supply_orders')->cascadeOnDelete();

            // buying | warehouse_delivery | warehouse_approval | invoice_upload | final_settlement
            $table->string('key');
            $table->string('status')->default('pending'); // pending | in_progress | done | rejected

            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['supply_order_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supply_order_stages');
    }
};
