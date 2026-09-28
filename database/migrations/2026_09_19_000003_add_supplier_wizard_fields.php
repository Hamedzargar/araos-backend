<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supplier wizard (4-step form):
     * - extended supplier profile columns (legal/natural, contacts, financial, VAT)
     * - work_areas taxonomy (main/sub tags) + supplier_work_area pivot
     * - supplier_documents (official newspaper / VAT cert / contract)
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('nature')->nullable();
            $table->string('company_name')->nullable();
            $table->string('registration_number')->nullable();
            $table->string('national_id')->nullable();
            $table->string('economic_code')->nullable();
            $table->string('supplier_name')->nullable();
            $table->string('national_code')->nullable();
            $table->text('head_office_address')->nullable();
            $table->text('warehouse_address')->nullable();
            $table->string('landline')->nullable();
            $table->string('mobile')->nullable();
            $table->string('second_landline')->nullable();
            $table->string('manager_name')->nullable();
            $table->string('manager_mobile')->nullable();
            $table->string('sales_contact_name')->nullable();
            $table->string('sales_contact_mobile')->nullable();
            $table->foreignId('supplier_marketer_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->string('financial_manager_name')->nullable();
            $table->string('financial_manager_mobile')->nullable();
            $table->string('account_holder')->nullable();
            $table->string('account_number')->nullable();
            $table->string('card_number')->nullable();
            $table->string('sheba_number')->nullable();
            $table->string('vat_status')->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
        });

        Schema::create('work_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->jsonb('main_areas')->nullable();
            $table->jsonb('sub_areas')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_work_area', function (Blueprint $table) {
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('work_area_id')->constrained('work_areas')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['supplier_id', 'work_area_id']);
        });

        Schema::create('supplier_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('kind');
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('file_name')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_documents');
        Schema::dropIfExists('supplier_work_area');
        Schema::dropIfExists('work_areas');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn([
                'nature',
                'company_name',
                'registration_number',
                'national_id',
                'economic_code',
                'supplier_name',
                'national_code',
                'head_office_address',
                'warehouse_address',
                'landline',
                'mobile',
                'second_landline',
                'manager_name',
                'manager_mobile',
                'sales_contact_name',
                'sales_contact_mobile',
                'supplier_marketer_id',
                'financial_manager_name',
                'financial_manager_mobile',
                'account_holder',
                'account_number',
                'card_number',
                'sheba_number',
                'vat_status',
                'department_id',
                'created_by',
            ]);
        });
    }
};
