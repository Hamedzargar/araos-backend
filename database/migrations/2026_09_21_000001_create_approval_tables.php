<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Approval workflow:
     * - suppliers.status locks the record while pending approval
     * - rejection_reasons lookup list (admin-managed, context-scoped)
     * - approval_requests polymorphic header + approval_request_steps children
     */
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->enum('status', ['pending_approval', 'approved', 'rejected'])->default('pending_approval');
            $table->index('status', 'suppliers_status_idx');
        });

        Schema::create('rejection_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('context');
            $table->string('title');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['context', 'is_active']);
        });

        // inquiry_suppliers.rejection_reason_id references the lookup table above
        // (declared here because rejection_reasons is created in this migration).
        Schema::table('inquiry_suppliers', function (Blueprint $table) {
            $table->foreign('rejection_reason_id')->references('id')->on('rejection_reasons')->nullOnDelete();
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('approvable_type');
            $table->unsignedBigInteger('approvable_id');
            $table->string('request_code')->unique();
            $table->string('context');
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('request_type');
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index(['approvable_type', 'approvable_id']);
        });

        Schema::create('approval_request_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->cascadeOnDelete();
            $table->integer('step_order');
            $table->string('step_title');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('rejection_reason_id')->nullable()->constrained('rejection_reasons')->nullOnDelete();
            $table->string('rejection_reason_title')->nullable();
            $table->text('rejection_notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['approval_request_id', 'step_order']);
        });
    }

    public function down(): void
    {
        Schema::table('inquiry_suppliers', function (Blueprint $table) {
            $table->dropForeign(['rejection_reason_id']);
        });

        Schema::dropIfExists('approval_request_steps');
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('rejection_reasons');

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};
