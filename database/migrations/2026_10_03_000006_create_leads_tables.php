<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();

            // Contact / organization
            $table->string('full_name');
            $table->string('organization_name');
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('organizational_unit')->nullable();
            $table->string('organizational_position')->nullable();
            $table->string('phone');
            $table->string('email')->nullable();
            $table->foreignId('input_source_id')->nullable()->constrained('input_sources')->nullOnDelete();
            $table->string('industry')->nullable();

            // Pipeline
            $table->string('stage')->default('lead');
            $table->string('pool')->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->timestamp('entered_stage_at')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->integer('sla_minutes')->nullable();

            // Ownership / intake
            $table->boolean('is_outbound')->default(false);
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();

            // Qualification
            $table->string('order_size')->nullable();
            $table->decimal('total_budget', 18, 2)->nullable();
            $table->decimal('purchase_volume', 18, 2)->nullable();
            $table->string('purchase_intent')->nullable();
            $table->text('lead_goal')->nullable();
            $table->string('occasion')->nullable();
            $table->string('time_lead_needs_to_order')->nullable();

            // Interaction / scheduling
            $table->string('preferred_interaction_type')->nullable();
            $table->string('interaction_status')->nullable();
            $table->foreignId('showroom_slot_id')->nullable()->constrained('showroom_slots')->nullOnDelete();
            $table->string('customer_site_suggested_date')->nullable();
            $table->string('customer_site_suggested_time')->nullable();
            $table->text('customer_site_address')->nullable();
            $table->foreignId('customer_site_address_id')->nullable()->constrained('customer_addresses')->nullOnDelete();
            $table->string('pre_invoice_code')->nullable()->unique();

            // Final info / pooling
            $table->timestamp('final_info_submitted_at')->nullable();
            $table->timestamp('follow_up_at')->nullable();
            $table->boolean('is_duplicate')->default(false);
            $table->boolean('is_correctable')->default(false);

            // Rejection
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['stage', 'pool']);
            $table->index('admin_id');
        });

        Schema::create('lead_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->text('body');
            $table->string('lead_stage')->nullable();
            $table->foreignId('noted_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('lead_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('leads')->cascadeOnDelete();
            $table->foreignId('bundle_id')->constrained('bundles')->cascadeOnDelete();
            $table->decimal('quantity', 12, 2)->default(1);
            $table->string('bundle_needed_date')->nullable();
            $table->timestamps();

            $table->unique(['lead_id', 'bundle_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_bundles');
        Schema::dropIfExists('lead_notes');
        Schema::dropIfExists('leads');
    }
};
