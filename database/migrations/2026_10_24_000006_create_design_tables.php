<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_item_id')->unique()->constrained('invoice_items')->cascadeOnDelete();
            $table->string('status')->default('pending'); // pending | in_progress | completed
            $table->timestamp('bom_approved_at')->nullable(); // design logged the ordered list
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('design_final_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_project_id')->unique()->constrained('design_projects')->cascadeOnDelete();
            $table->json('snapshots')->nullable(); // frozen bundle brief fields
            $table->text('notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('design_final_briefs');
        Schema::dropIfExists('design_projects');
    }
};
