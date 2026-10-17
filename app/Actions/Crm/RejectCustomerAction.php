<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Customer;
use App\Models\RejectionReason;
use Illuminate\Support\Facades\DB;

class RejectCustomerAction
{
    /**
     * Reject a customer: mark it unverified with a reason and move all of its
     * leads to the Death Pool.
     */
    public function execute(Customer $customer, int $rejectionReasonId, ?string $notes): Customer
    {
        return DB::transaction(function () use ($customer, $rejectionReasonId, $notes) {
            $reason = RejectionReason::find($rejectionReasonId);

            $customer->update([
                'is_verified' => false,
                'rejection_reason_id' => $rejectionReasonId,
                'rejection_reason_title' => $reason?->title,
                'rejection_notes' => $notes,
            ]);

            foreach ($customer->leads()->get() as $lead) {
                $lead->update([
                    'stage' => LeadStage::DeathPool->value,
                    'rejection_reason_id' => $rejectionReasonId,
                    'rejection_reason_title' => $reason?->title,
                    'rejection_notes' => $notes,
                    'entered_stage_at' => now(),
                ]);

                (new RecalculateLeadAction)->execute($lead->fresh());
            }

            return $customer->fresh();
        });
    }
}
