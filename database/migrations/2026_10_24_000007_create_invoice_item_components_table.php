<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_item_components', function (Blueprint $table) {
            $table->id();

            // The invoice line this component belongs to. Nullable so manual
            // (procurement) supply orders can also use this line table.
            $table->foreignId('invoice_item_id')->nullable()->constrained('invoice_items')->cascadeOnDelete();

            // The supplier order this component is placed on (set at finance_approved).
            $table->foreignId('supply_order_id')->nullable()->constrained('supply_orders')->nullOnDelete();

            // Where the component came from in the bundle.
            $table->foreignId('bundle_bom_item_id')->nullable()->constrained('bundle_bom_items')->nullOnDelete();
            $table->foreignId('bundle_branding_id')->nullable()->constrained('bundle_brandings')->nullOnDelete();

            // The effective product (the chosen alternative, or the main product).
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->unsignedInteger('ordered_quantity')->default(0);
            $table->unsignedInteger('delivered_quantity')->default(0);

            // BOM node check mode (normal | mandatory); null for branding rows.
            $table->string('check_mode')->nullable();

            // Roles (a product can carry more than one).
            $table->boolean('is_bom')->default(false);
            $table->boolean('is_branding')->default(false);
            $table->boolean('is_custom_print')->default(false);
            $table->boolean('is_cloud')->default(false);

            // Design flags.
            $table->boolean('design_sync_needed')->default(false);
            $table->boolean('design_review_needed')->default(false);
            $table->boolean('supplier_design_approved')->nullable();
            $table->boolean('supplier_approved')->default(false);

            // Design detail.
            $table->string('design_control_status')->nullable(); // unchanged | substituted | new_file_needed
            $table->foreignId('substituted_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('width', 12, 4)->nullable();
            $table->decimal('height', 12, 4)->nullable();
            $table->string('box_dimensions')->nullable();
            $table->string('box_material')->nullable();
            $table->string('item_type')->nullable();
            $table->boolean('has_substituted_goods')->nullable();
            $table->text('substitution_reason')->nullable();

            // Frozen product-file / branding snapshots (files[], branding{}).
            $table->json('snapshots')->nullable();

            $table->text('notes')->nullable();
            $table->timestamp('approved_at')->nullable();

            // Supplier rejection (latest), scoped by context.
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->text('rejection_notes')->nullable();
            $table->string('rejection_context')->nullable(); // supply_order_design | supply_order

            $table->timestamps();

            $table->index(['invoice_item_id', 'product_id']);
            $table->index('supply_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_item_components');
    }
};
