<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Models\ProductionBatch;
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

        $batch->update([
            'delivered_to_delivery_at' => now(),
            'delivered_to_delivery_by' => $actorId,
        ]);

        return $batch->fresh();
    }
}
