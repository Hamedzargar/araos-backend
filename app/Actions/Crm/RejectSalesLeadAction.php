<?php

namespace App\Actions\Crm;

use App\Enums\LeadStage;
use App\Models\Lead;
use Illuminate\Validation\ValidationException;

class RejectSalesLeadAction
{
    /**
     * Sales sends a lead to the Cold Pool with a reason (sale stages or a
     * cancelled lead waiting for the sales reaction).
     *
     * @throws ValidationException when the lead is not eligible.
     */
    public function execute(Lead $lead, int $rejectionReasonId, ?string $notes): Lead
    {
        // sady: در مراحل پیش‌فاکتور لغو باید از مسیر لغو سفارش انجام شود
        if (in_array($lead->stage?->value, [
            LeadStage::Funnel4->value,
            LeadStage::Funnel5->value,
            LeadStage::Invoiced->value,
        ], true)) {
            throw ValidationException::withMessages([
                'lead' => 'در مرحلهٔ پیش‌فاکتور امکان ارسال به استخر سرد وجود ندارد؛ ابتدا سفارش را لغو کنید.',
            ]);
        }

        if (! $lead->isInSaleStage() && $lead->stage !== LeadStage::Cancelled) {
            throw ValidationException::withMessages([
                'lead' => 'ارسال به استخر سرد فقط برای لیدهای مراحل فروش یا لغو‌شده امکان‌پذیر است.',
            ]);
        }

        return (new RejectLeadAction)->execute($lead, $rejectionReasonId, $notes, 'sales');
    }
}
