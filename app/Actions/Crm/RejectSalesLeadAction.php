<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use Illuminate\Validation\ValidationException;

class RejectSalesLeadAction
{
    /**
     * Sales rejects a lead: it is sent to the Cold Pool with a reason
     * (sale stages only).
     *
     * @throws ValidationException when the lead is not in a sale stage.
     */
    public function execute(Lead $lead, int $rejectionReasonId, ?string $notes): Lead
    {
        if (! $lead->isInSaleStage()) {
            throw ValidationException::withMessages([
                'lead' => 'رد لید فقط در مرحله فروش امکان‌پذیر است.',
            ]);
        }

        return (new RejectLeadAction)->execute($lead, $rejectionReasonId, $notes);
    }
}
