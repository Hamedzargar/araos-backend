<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use App\Models\ProductionUnit;

class SyncProductionBatchStatusAction
{
    public function execute(ProductionUnit $unit): ProductionBatch
    {
        $batch = $unit->batch;

        if ($batch->status === ProductionBatchStatus::Paused) {
            return $batch->fresh();
        }

        if (in_array($unit->status, [ProductionUnitStatus::Assembled, ProductionUnitStatus::QcPassed], true) && $batch->started_at === null) {
            $batch->update(['started_at' => $unit->assembled_at ?? now()]);
        }

        if (in_array($unit->status, [ProductionUnitStatus::Assembled, ProductionUnitStatus::QcPassed], true)) {
            $batch->update(['status' => ProductionBatchStatus::Assembling->value]);
        }

        return $batch->fresh();
    }
}
