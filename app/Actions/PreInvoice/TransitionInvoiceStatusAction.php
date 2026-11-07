<?php

namespace App\Actions\PreInvoice;

use App\Actions\Design\CreateDesignProjectsAction;
use App\Actions\Production\ScheduleProductionAction;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves an invoice along its lifecycle. Reaching `finance_approved` commits the
 * order to production (capacity reserved, supply orders created); cancelling
 * releases everything.
 */
class TransitionInvoiceStatusAction
{
    public function execute(Invoice $invoice, InvoiceStatus $target, ?int $adminId = null): Invoice
    {
        if (! $invoice->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => 'انتقال وضعیت نامعتبر است.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $target, $adminId) {
            $invoice->update(['status' => $target->value]);

            if ($target === InvoiceStatus::FinanceApproved) {
                (new CreateInvoiceRemainingPaymentAction)->execute($invoice, $adminId);
                (new ScheduleProductionAction)->execute($invoice, $adminId);
                (new CreateDesignProjectsAction)->execute($invoice);

                // The lead's pre-invoice became a confirmed order.
                $invoice->lead?->update([
                    'stage' => LeadStage::Invoiced->value,
                    'entered_stage_at' => now(),
                ]);
            }

            if ($target === InvoiceStatus::Cancelled) {
                (new ReleaseInvoiceCapacityAction)->execute($invoice);
            }

            return $invoice->fresh();
        });
    }
}
