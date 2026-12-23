<?php

namespace App\Actions\Supplier;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApproveSupplierAction
{
    public function execute(Supplier $supplier, ?int $assignedAdminId = null): Supplier
    {
        return DB::transaction(function () use ($supplier, $assignedAdminId) {
            if ($supplier->status !== SupplierStatus::PendingApproval) {
                throw ValidationException::withMessages([
                    'status' => 'این تامین‌کننده در وضعیت قابل تصمیم نیست.',
                ]);
            }

            if ($assignedAdminId !== null) {
                $supplier->update(['assigned_admin_id' => $assignedAdminId]);
                $supplier->refresh();
            }

            if (! $supplier->assigned_admin_id) {
                throw ValidationException::withMessages([
                    'assigned_admin_id' => 'انتخاب مسئول تامین‌کننده قبل از بررسی الزامی است.',
                ]);
            }

            $supplier->update([
                'is_approved' => true,
                'status' => SupplierStatus::Approved->value,
                'rejection_reason_id' => null,
                'rejection_reason_title' => null,
                'rejection_notes' => null,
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
