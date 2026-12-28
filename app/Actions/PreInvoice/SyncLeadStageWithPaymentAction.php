<?php

namespace App\Actions\PreInvoice;

use App\Actions\Crm\RecalculateLeadAction;
use App\Actions\Crm\ResetLeadAssignmentSlaAction;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\Invoice;
use App\Models\Lead;

class SyncLeadStageWithPaymentAction
{
    /**
     * sady: مرحلهٔ لید را بر اساس وضعیت فاکتور و پیشرفت پرداخت همگام می‌کند:
     * - تا وقتی فاکتور واقعاً تبدیل نشده (pre_invoice) → Funnel 4 (پیش‌فاکتور)
     * - فاکتور تبدیل‌شده از ۷۰٪ تا قبل از تسویه → Funnel 5 (پیش‌فاکتور رسمی)
     * - فاکتور تبدیل‌شده و پرداخت کامل (تسویه) → Invoiced (فاکتور رسمی)
     *
     * رفتار مالی/تبدیل پیش‌فاکتور در ۷۰٪ دست‌نخورده است.
     */
    public function execute(Invoice $invoice): ?Lead
    {
        $invoice = $invoice->fresh();

        if (! $invoice || $invoice->status === InvoiceStatus::Cancelled) {
            return null;
        }

        $lead = $invoice->lead;

        if (! $lead) {
            return null;
        }

        if (! in_array($lead->stage?->value, [
            LeadStage::Funnel3->value,
            LeadStage::Funnel4->value,
            LeadStage::Funnel5->value,
            LeadStage::Invoiced->value,
        ], true)) {
            return $lead;
        }

        $target = $this->targetStage($invoice);

        if ($lead->stage === $target) {
            return $lead;
        }

        $lead->update([
            'stage' => $target->value,
            'entered_stage_at' => now(),
        ]);

        $lead = $lead->fresh();

        // sady: تایمر مرحلهٔ قبلی تمام و تایمر مستقل مرحلهٔ جدید اعمال/پاک می‌شود
        (new ResetLeadAssignmentSlaAction)->execute($lead, $target);

        return (new RecalculateLeadAction)->execute($lead->fresh());
    }

    protected function targetStage(Invoice $invoice): LeadStage
    {
        // sady: تا وقتی فاکتور واقعاً تبدیل نشده، لید در Funnel 4 (پیش‌فاکتور) می‌ماند
        // تا لغو از Funnel 5 همیشه تبدیل‌شده باشد و به «لغو شده» برسد.
        if (! $invoice->status->isInvoice()) {
            return LeadStage::Funnel4;
        }

        if ($invoice->isFullyPaid()) {
            return LeadStage::Invoiced;
        }

        $threshold = round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2);

        return $invoice->conversionPaidPercent() >= $threshold
            ? LeadStage::Funnel5
            : LeadStage::Funnel4;
    }
}
