<?php

namespace App\Support;

class ProductionQcProgress
{
    public static function make(int $target, int $scanned): array
    {
        $target = max(0, $target);
        $scanned = max(0, $scanned);

        return [
            'target' => $target,
            'scanned' => $scanned,
            'remaining' => max(0, $target - $scanned),
            'progress_percent' => $target > 0
                ? min(100, (int) round($scanned / $target * 100))
                : 0,
            'is_complete' => $target > 0 && $scanned >= $target,
        ];
    }
}
