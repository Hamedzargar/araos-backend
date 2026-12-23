<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->boolean('is_approved')->default(false)->after('is_active');
            $table->foreignId('rejection_reason_id')
                ->nullable()
                ->after('is_approved')
                ->constrained('rejection_reasons')
                ->nullOnDelete();
            $table->string('rejection_reason_title')->nullable()->after('rejection_reason_id');
            $table->text('rejection_notes')->nullable()->after('rejection_reason_title');
        });

        $this->backfillFromApprovalRequests();

        Schema::dropIfExists('approval_request_steps');
        Schema::dropIfExists('approval_requests');
    }

    public function down(): void
    {
        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rejection_reason_id');
            $table->dropColumn(['is_approved', 'rejection_reason_title', 'rejection_notes']);
        });
    }

    private function backfillFromApprovalRequests(): void
    {
        if (! Schema::hasTable('approval_requests')) {
            return;
        }

        $requests = DB::table('approval_requests')
            ->where('approvable_type', 'App\\Models\\Supplier')
            ->orderBy('id')
            ->get()
            ->keyBy('approvable_id');

        foreach ($requests as $supplierId => $request) {
            $status = match ($request->status) {
                'approved' => 'approved',
                'rejected' => 'rejected',
                default => 'pending_approval',
            };

            $rejectedStep = $request->status === 'rejected'
                ? DB::table('approval_request_steps')
                    ->where('approval_request_id', $request->id)
                    ->where('status', 'rejected')
                    ->orderBy('step_order')
                    ->first()
                : null;

            DB::table('suppliers')->where('id', $supplierId)->update([
                'is_approved' => $request->status === 'approved',
                'status' => $status,
                'rejection_reason_id' => $rejectedStep->rejection_reason_id ?? null,
                'rejection_reason_title' => $rejectedStep->rejection_reason_title ?? null,
                'rejection_notes' => $rejectedStep->rejection_notes ?? null,
            ]);
        }
    }
};
