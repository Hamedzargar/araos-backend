<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\RejectionReason;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RejectSupplierAction
{
    public function execute(Supplier $supplier, int $rejectionReasonId, ?string $notes = null): Supplier
    {
        return DB::transaction(function () use ($supplier, $rejectionReasonId, $notes) {
            if ($supplier->status !== SupplierStatus::PendingApproval) {
                throw ValidationException::withMessages([
                    'status' => 'این تامین‌کننده در وضعیت قابل تصمیم نیست.',
                ]);
            }

            $reason = RejectionReason::findOrFail($rejectionReasonId);

            $supplier->update([
                'is_approved' => false,
                'status' => SupplierStatus::Rejected->value,
                'rejection_reason_id' => $reason->id,
                'rejection_reason_title' => $reason->title,
                'rejection_notes' => $notes,
            ]);

            return $supplier->load([
                'workAreas',
                'categories',
                'phones',
                'bankAccounts',
                'connectedGoods',
                'documents',
                'assignedAdmin',
            ]);
        });
    }
}
