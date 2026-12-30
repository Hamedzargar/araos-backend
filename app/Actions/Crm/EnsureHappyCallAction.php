<?php

namespace App\Actions\Crm;

use App\Models\CustomerUnitCrmSpecialist;
use App\Models\HappyCall;
use App\Models\Invoice;
use App\Support\CrmAccess;

class EnsureHappyCallAction
{
    /**
     * Create the happy-call record for a delivered order and route it to the
     * customer + unit CRM specialist when one is bound.
     */
    public function execute(Invoice $invoice): HappyCall
    {
        if ($existing = HappyCall::where('invoice_id', $invoice->id)->first()) {
            return $existing;
        }

        $invoice->loadMissing(['customerUser', 'lead.customerUser']);

        $customerUser = $invoice->customerUser ?? $invoice->lead?->customerUser;
        $customerUserId = $invoice->customer_user_id ?? $customerUser?->id;
        $unit = $customerUser?->organizational_unit;

        $specialist = null;
        $assignedBy = null;
        $assignedAt = null;

        if ($invoice->customer_id !== null && $unit !== null) {
            $binding = CustomerUnitCrmSpecialist::query()
                ->where('customer_id', $invoice->customer_id)
                ->where('organization_unit', $unit)
                ->with('admin')
                ->first();

            if ($binding?->admin && CrmAccess::isCrmSpecialist($binding->admin)) {
                $specialist = $binding->admin;
                $assignedBy = $binding->assigned_by;
                $assignedAt = now();
            }
        }

        // sady: ورود به صف ارزیابی CRM بعد از تحویل، با تاخیر قابل تنظیم (روز)
        $delayDays = max(0, (int) config('crm.happy_call_delay_days', 7));
        $availableAt = now()->addDays($delayDays);

        $happyCall = HappyCall::create([
            'invoice_id' => $invoice->id,
            'customer_id' => $invoice->customer_id,
            'customer_user_id' => $customerUserId,
            'organization_unit' => $unit,
            'crm_specialist_id' => $specialist?->id,
            'assigned_by' => $assignedBy,
            'assigned_at' => $assignedAt,
            'available_at' => $availableAt,
            'notified_at' => null,
        ]);

        // sady: اگر تاخیر صفر است، همان لحظه تخصیص/نوتیف انجام شود؛ در غیر این صورت command زمان‌بندی‌شده در موعد انجام می‌دهد
        if ($availableAt->lte(now())) {
            $recorder = new RecordHappyCallAssignmentAction;

            if ($specialist) {
                $recorder->assigned($happyCall, $specialist, null, true);
            } else {
                $recorder->unassigned($happyCall);
            }

            $happyCall->update(['notified_at' => now()]);
        }

        return $happyCall;
    }
}
