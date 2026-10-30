<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Models\SalesMeeting;
use Illuminate\Support\Facades\DB;

class AdvanceSalesMeetingStatusAction
{
    /**
     * Move a sales meeting one step forward in its lifecycle. Reaching the
     * pre-invoice step generates the lead's one-time pre-invoice code; reaching
     * Completed reuses CompleteSalesMeetingAction (records the visit and books
     * the showroom slot). Terminal/off-track statuses are left untouched.
     */
    public function execute(SalesMeeting $meeting): SalesMeeting
    {
        $next = $meeting->status?->next();

        if ($next === null) {
            return $meeting;
        }

        if ($next === SalesMeetingStatus::Completed) {
            return (new CompleteSalesMeetingAction)->execute($meeting);
        }

        return DB::transaction(function () use ($meeting, $next) {
            $meeting->update(['status' => $next->value]);

            if ($next === SalesMeetingStatus::PreInvoice) {
                $lead = $meeting->lead;

                if ($lead) {
                    (new GeneratePreInvoiceCodeAction)->execute($lead);
                }
            }

            return $meeting->fresh();
        });
    }
}
