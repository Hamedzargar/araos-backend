<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->renameColumn('preferred_interaction_type', 'connection_type');
            $table->renameColumn('pre_invoice_code', 'lead_code');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('lead_type')->nullable();
            $table->string('interaction_type')->nullable();
            $table->foreignId('request_category_id')->nullable()->constrained('lead_categories')->nullOnDelete();
            $table->text('request_title')->nullable();
            $table->string('referrer_name')->nullable();
            $table->string('referrer_phone')->nullable();
            $table->string('other_channel_name')->nullable();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn([
                'is_outbound',
                'interaction_status',
                'deadline',
                'sla_minutes',
                'lead_goal',
                'occasion',
                'time_lead_needs_to_order',
            ]);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_active')->default(true);
            $table->string('other_industry')->nullable();
            $table->string('organization_size')->default('small');
            $table->string('email')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejection_reason_id');
            $table->dropColumn([
                'is_verified',
                'rejection_reason_title',
                'rejection_notes',
                'organization_work_area',
            ]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number')->nullable()->change();
        });

        Schema::table('sales_meetings', function (Blueprint $table) {
            $table->dropColumn('notes');
        });

        Schema::table('input_sources', function (Blueprint $table) {
            $table->boolean('requires_referrer')->default(false);
            $table->boolean('requires_other_name')->default(false);
        });

        Schema::table('price_inquiry_requests', function (Blueprint $table) {
            $table->foreignId('lead_item_id')->nullable()->constrained('lead_items')->nullOnDelete();
            $table->foreignId('lead_item_component_id')->nullable()->constrained('lead_item_components')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('price_inquiry_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_item_id');
            $table->dropConstrainedForeignId('lead_item_component_id');
        });

        Schema::table('input_sources', function (Blueprint $table) {
            $table->dropColumn(['requires_referrer', 'requires_other_name']);
        });

        Schema::table('sales_meetings', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone_number')->nullable(false)->change();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('organization_work_area')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['is_active', 'other_industry', 'organization_size', 'email']);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->boolean('is_outbound')->default(false);
            $table->string('interaction_status')->nullable();
            $table->timestamp('deadline')->nullable();
            $table->integer('sla_minutes')->nullable();
            $table->text('lead_goal')->nullable();
            $table->string('occasion')->nullable();
            $table->string('time_lead_needs_to_order')->nullable();
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('request_category_id');
            $table->dropColumn([
                'lead_type',
                'interaction_type',
                'request_title',
                'referrer_name',
                'referrer_phone',
                'other_channel_name',
            ]);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->renameColumn('connection_type', 'preferred_interaction_type');
            $table->renameColumn('lead_code', 'pre_invoice_code');
        });
    }
};
