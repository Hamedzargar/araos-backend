<?php

namespace App\Actions\Production;

use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Models\Admin;
use App\Models\ProductionBatch;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class SendProductionBatchToDeliveryAction
{
    public function execute(ProductionBatch $batch, ?int $actorId = null): ProductionBatch
    {
        if ($batch->delivered_to_delivery_at !== null) {
            return $batch->fresh();
        }

        if ($batch->status !== ProductionBatchStatus::Completed) {
            throw ValidationException::withMessages([
                'status' => 'فقط بچ تکمیل‌شده قابل ارسال به واحد تحویل است.',
            ]);
        }

        $batch->loadMissing('invoiceItem.invoice');

        if ($batch->invoiceItem?->invoice?->status === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages([
                'invoice' => 'سفارش لغو شده است.',
            ]);
        }

        $batch->update([
            'delivered_to_delivery_at' => now(),
            'delivered_to_delivery_by' => $actorId,
        ]);

        $actor = $actorId ? Admin::find($actorId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'production.deliveries.view',
                'production.deliveries.manage',
                'production.operations.manage',
            ),
            NotificationCatalog::productionBatchSentToDelivery($batch, $actor),
            $actor,
        );

        return $batch->fresh();
    }
}
