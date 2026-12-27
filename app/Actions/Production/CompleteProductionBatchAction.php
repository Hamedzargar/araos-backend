<?php

namespace App\Actions\Production;

use App\Actions\PreInvoice\SyncInvoiceDelayAction;
use App\Enums\ProductionBatchStatus;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class CompleteProductionBatchAction
{
    public function execute(ProductionBatch $batch, ?int $actorId = null, ?string $notes = null): ProductionBatch
    {
        if ($batch->status === ProductionBatchStatus::Completed) {
            return $batch->fresh();
        }

        if (in_array($batch->status, [
            ProductionBatchStatus::Paused,
            ProductionBatchStatus::Stopped,
            ProductionBatchStatus::Cancelled,
        ], true)) {
            throw ValidationException::withMessages([
                'status' => 'این بچ در وضعیت فعلی قابل اتمام نیست.',
            ]);
        }

        if ($batch->needs_reschedule) {
            throw ValidationException::withMessages([
                'status' => 'این بچ نیاز به زمان‌بندی مجدد دارد و قابل اتمام نیست.',
            ]);
        }

        if ($batch->status !== ProductionBatchStatus::Started) {
            throw ValidationException::withMessages([
                'status' => 'ابتدا باید بچ شروع شود.',
            ]);
        }

        $progress = $batch->qcSummary();

        if (! $progress['is_complete']) {
            throw ValidationException::withMessages([
                'qc' => "هنوز {$progress['remaining']} واحد اسکن QC نشده است.",
            ]);
        }

        $batch->update([
            'status' => ProductionBatchStatus::Completed->value,
            'completed_at' => now(),
            'completed_by' => $actorId,
            'completion_notes' => $notes,
        ]);

        $batch->loadMissing('invoiceItem.invoice');

        if ($invoice = $batch->invoiceItem?->invoice) {
            (new SyncInvoiceDelayAction)->execute($invoice);
        }

        $actor = $actorId ? Admin::find($actorId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'production.operations.manage',
                'production.batches.manage',
                'production.deliveries.view',
            ),
            NotificationCatalog::productionBatchCompleted($batch, $actor),
            $actor,
        );

        return $batch->fresh();
    }
}
