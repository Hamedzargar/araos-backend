<?php

namespace Database\Seeders;

use App\Actions\Approval\DecideApprovalRequestAction;
use App\Enums\ApprovalRequestStatus;
use App\Models\Admin;
use App\Models\RejectionReason;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierApprovalSeeder extends Seeder
{
    public function run(): void
    {
        $admin = Admin::where('email', 'tester@ara.com')->first() ?? Admin::first();

        if (! $admin) {
            return;
        }

        auth('admin-api')->setUser($admin);

        $reason = RejectionReason::where('context', 'supplier')->first();

        $suppliers = Supplier::where('status', 'pending_approval')->orderBy('id')->get();

        foreach ($suppliers as $index => $supplier) {
            $request = $supplier->approvalRequests()
                ->where('status', ApprovalRequestStatus::Pending->value)
                ->latest('id')
                ->first();

            if (! $request) {
                continue;
            }

            $request->load('steps');

            $decisions = $request->steps->map(function ($step) use ($index, $reason) {
                if ($index === 6 && $step->step_order === 1) {
                    return [
                        'step_id' => $step->id,
                        'action' => 'reject',
                        'rejection_reason_id' => $reason?->getKey(),
                        'rejection_notes' => 'مدارک هویتی ناقص است.',
                    ];
                }

                return [
                    'step_id' => $step->id,
                    'action' => 'approve',
                ];
            })->all();

            (new DecideApprovalRequestAction)->execute($request, $decisions);
        }
    }
}
