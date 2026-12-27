<?php

namespace App\Actions\PreInvoice;

use App\Actions\Design\CreateDesignProjectsAction;
use App\Actions\Production\ScheduleProductionAction;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Models\Admin;
use App\Models\Invoice;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission(
                'sales.pre-invoices.manage',
                'sales.pre-invoices.view',
                'finance.pre-invoices.manage',
            );

            if ($invoice->created_by) {
                $recipients->push(Admin::find($invoice->created_by));
            }

            if ($target === InvoiceStatus::FinanceApproved) {
                Notifier::toAdmins($recipients, NotificationCatalog::invoiceFinanceApproved($invoice, $actor), $actor);
                Notifier::toAdmins($recipients, NotificationCatalog::preInvoiceConverted($invoice, $actor), $actor);
            } elseif (in_array($target, [
                InvoiceStatus::Supply,
                InvoiceStatus::Production,
                InvoiceStatus::ReadyForDelivery,
                InvoiceStatus::Completed,
            ], true)) {
                Notifier::toAdmins(
                    $recipients,
                    NotificationCatalog::invoiceStatusChanged($invoice, $target->label(), $actor),
                    $actor,
                );
            } elseif ($target === InvoiceStatus::Cancelled) {
                Notifier::toAdmins($recipients, NotificationCatalog::invoiceCancelled($invoice, $actor), $actor);
            }

            return $invoice->fresh();
        });
    }
}
