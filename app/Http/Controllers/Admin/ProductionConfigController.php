<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductionShift;
use App\Http\Controllers\Controller;
use App\Models\RejectionReason;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProductionConfigController extends Controller
{
    /**
     * Production reference data for the UI: the fixed shift windows and the
     * capacity rates. These live in config, so the frontend reads them here
     * instead of hardcoding.
     */
    public function show(): JsonResponse
    {
        $shifts = collect(ProductionShift::cases())->map(fn (ProductionShift $shift) => [
            'value' => $shift->value,
            'label' => $shift->label(),
            'start' => $shift->start(),
            'end' => $shift->end(),
            'minutes' => $shift->minutes(),
        ])->values();

        return ApiResponse::success([
            'shifts' => $shifts,
            'auto_fill_rate' => (float) config('production.auto_fill_rate'),
            'critical_rate' => (float) config('production.critical_rate'),
            'horizon_days' => (int) config('production.horizon_days'),
            'buffer_days' => (int) config('production.buffer_days'),
        ]);
    }

    public function stopReasons(): JsonResponse
    {
        $reasons = RejectionReason::query()
            ->where('context', 'production_stop')
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'title']);

        return ApiResponse::success([
            'stop_reasons' => $reasons->map(fn (RejectionReason $reason) => [
                'id' => $reason->id,
                'title' => $reason->title,
            ])->values(),
        ]);
    }
}
