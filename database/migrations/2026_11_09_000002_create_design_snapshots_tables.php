<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('design_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained('invoice_items')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->unique(['invoice_item_id', 'version']);
            $table->index(['invoice_id', 'status']);
        });

        Schema::create('design_snapshot_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('design_snapshot_id')->constrained('design_snapshots')->cascadeOnDelete();
            $table->string('part');
            $table->foreignId('component_id')->nullable()->constrained('invoice_item_components')->nullOnDelete();
            $table->json('files')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('supplier_approved_at')->nullable();
            $table->timestamp('supplier_rejected_at')->nullable();
            $table->timestamps();

            $table->index(['design_snapshot_id', 'part']);
        });

        Schema::table('supply_orders', function (Blueprint $table) {
            $table->foreignId('design_snapshot_id')->nullable()->after('invoice_item_component_id')
                ->constrained('design_snapshots')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supply_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('design_snapshot_id');
        });

        Schema::dropIfExists('design_snapshot_parts');
        Schema::dropIfExists('design_snapshots');
    }
};
