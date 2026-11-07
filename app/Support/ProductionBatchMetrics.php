<?php

namespace App\Support;

use App\Models\ProductionBatch;

class ProductionBatchMetrics
{
    public static function actualSeconds(ProductionBatch $batch): int
    {
        if ($batch->started_at === null || $batch->completed_at === null) {
            return 0;
        }

        $seconds = $batch->completed_at->getTimestamp() - $batch->started_at->getTimestamp();
        $paused = 0;

        foreach ($batch->productionStops as $stop) {
            if ($stop->started_at === null) {
                continue;
            }

            $start = max($batch->started_at->getTimestamp(), $stop->started_at->getTimestamp());
            $end = min($batch->completed_at->getTimestamp(), ($stop->resumed_at ?? now())->getTimestamp());

            $paused += max(0, $end - $start);
        }

        return max(0, $seconds - $paused);
    }
}
