<?php

namespace App\Actions\Design;

use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Enums\DesignProjectStatus;
use App\Models\DesignProject;
use App\Models\Invoice;

/**
 * Recomputes a design project's status from its rows + final brief, and sets the
 * invoice's `design_done` flag once every project of the invoice is completed.
 */
class SyncDesignProjectAction
{
    public function execute(DesignProject $project): DesignProject
    {
        $project->refresh();

        $itemsApproved = $project->items()->whereNull('approved_at')->doesntExist();
        $briefApproved = $project->finalBrief()->whereNotNull('approved_at')->exists();
        $allApproved = $itemsApproved && $briefApproved;

        if ($allApproved) {
            $project->update([
                'status' => DesignProjectStatus::Completed->value,
                'approved_at' => $project->approved_at ?? now(),
            ]);
        } else {
            // sady: تایید تامین‌کننده و تایید بریف هم به معنی شروع کار هستند
            $hasWork = $project->items()->whereNotNull('approved_at')->exists()
                || $project->items()->whereNotNull('notes')->exists()
                || $project->items()->where('supplier_design_approved', true)->exists()
                || $project->finalBrief()->whereNotNull('notes')->exists()
                || $project->finalBrief()->whereNotNull('approved_at')->exists();

            $project->update([
                'status' => $hasWork ? DesignProjectStatus::InProgress->value : DesignProjectStatus::Pending->value,
                'approved_at' => null,
            ]);
        }

        $this->syncInvoice($project->invoiceItem?->invoice);

        return $project->fresh();
    }

    protected function syncInvoice(?Invoice $invoice): void
    {
        if (! $invoice) {
            return;
        }

        $allDone = $invoice->designProjects()
            ->where('status', '!=', DesignProjectStatus::Completed->value)
            ->doesntExist();

        if ($allDone && ! $invoice->design_done) {
            $invoice->update(['design_done' => true]);
            (new SyncInvoiceStageAction)->execute($invoice);
        } elseif (! $allDone && $invoice->design_done) {
            $invoice->update(['design_done' => false]);
        }
    }
}
