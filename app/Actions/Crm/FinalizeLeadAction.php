<?php

namespace App\Actions\Crm;

use App\Enums\SalesMeetingStatus;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinalizeLeadAction
{
    /**
     * Finalize a sale: the final budget/volume and products must be present,
     * then the lead's sales meeting and the lead stage each advance exactly one
     * step. Reaching the Invoice stage generates the one-time pre-invoice code.
     *
     * @throws ValidationException when the lead is not ready to be finalized.
     */
    public function execute(Lead $lead): Lead
    {
        $this->guard($lead);

        return DB::transaction(function () use ($lead) {
            $this->advanceMeeting($lead);

            return (new AdvanceLeadStageAction)->execute($lead->fresh());
        });
    }

    protected function guard(Lead $lead): void
    {
        if (! $lead->isInSaleStage()) {
            throw ValidationException::withMessages([
                'lead' => 'نهایی‌سازی فقط در مرحله فروش امکان‌پذیر است.',
            ]);
        }

        if ($lead->total_budget === null || $lead->purchase_volume === null) {
            throw ValidationException::withMessages([
                'total_budget' => 'بودجه کل و حجم خرید باید ثبت شده باشد.',
            ]);
        }

        if ($lead->bundles()->doesntExist()) {
            throw ValidationException::withMessages([
                'requested_products' => 'حداقل یک محصول باید انتخاب شده باشد.',
            ]);
        }
    }

    /**
     * Move the lead's sales meeting one step forward (including fast-track,
     * whose meeting is never recorded as a visit).
     */
    protected function advanceMeeting(Lead $lead): void
    {
        $meeting = $lead->salesMeetings()
            ->whereIn('status', [
                SalesMeetingStatus::PendingDecision->value,
                SalesMeetingStatus::PreInvoice->value,
            ])
            ->latest('id')
            ->first();

        if ($meeting) {
            (new AdvanceSalesMeetingStatusAction)->execute($meeting);
        }
    }
}
