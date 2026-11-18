<?php

namespace App\Support;

use App\Models\ProductionBatch;

class ProductionBatchMetrics
{
    /**
     * Elapsed production time so far (or final when completed/stopped), minus
     * overlapping stop durations. Works for running batches too.
     */
    public static function elapsedSeconds(ProductionBatch $batch): int
    {
        if ($batch->started_at === null) {
            return 0;
        }

        $end = $batch->completed_at ?? $batch->stopped_at ?? now();
        $seconds = $end->getTimestamp() - $batch->started_at->getTimestamp();
        $paused = 0;

        foreach ($batch->productionStops as $stop) {
            if ($stop->started_at === null) {
                continue;
            }

            $start = max($batch->started_at->getTimestamp(), $stop->started_at->getTimestamp());
            $stopEnd = $stop->resumed_at ?? $end;
            $endTimestamp = min($end->getTimestamp(), $stopEnd->getTimestamp());

            $paused += max(0, $endTimestamp - $start);
        }

        return max(0, $seconds - $paused);
    }

    /**
     * Final production time of a completed batch.
     */
    public static function actualSeconds(ProductionBatch $batch): int
    {
        if ($batch->completed_at === null) {
            return 0;
        }

        return self::elapsedSeconds($batch);
    }
}
