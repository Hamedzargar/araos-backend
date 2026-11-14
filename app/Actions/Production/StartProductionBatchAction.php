<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Models\ProductionBatch;
use Illuminate\Validation\ValidationException;

class StartProductionBatchAction
{
    public function execute(ProductionBatch $batch, ?int $actorId = null): ProductionBatch
    {
        if ($batch->status === ProductionBatchStatus::Started) {
            return $batch->fresh();
        }

        if ($batch->status !== ProductionBatchStatus::WaitingForStart) {
            throw ValidationException::withMessages([
                'status' => 'این بچ در وضعیت قابل شروع نیست.',
            ]);
        }

        $batch->update([
            'status' => ProductionBatchStatus::Started->value,
            'started_at' => $batch->started_at ?? now(),
        ]);

        return $batch->fresh();
    }
}
