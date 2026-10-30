<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductionShift;
use App\Enums\ProductionSlotStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreProductionSlotRequest;
use App\Http\Requests\Production\UpdateProductionSlotRequest;
use App\Http\Resources\ProductionSlotResource;
use App\Models\ProductionSlot;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionSlotController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $slots = ProductionSlot::query()
            ->withCount('batches')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('from'), fn ($q) => $q->where('date', '>=', JalaliDate::parseDateInput($request->input('from'))?->toDateString()))
            ->when($request->filled('to'), fn ($q) => $q->where('date', '<=', JalaliDate::parseDateInput($request->input('to'))?->toDateString()))
            ->orderBy('date')
            ->orderBy('shift')
            ->paginate($request->integer('per_page', 30));

        return ProductionSlotResource::collection($slots);
    }

    public function store(StoreProductionSlotRequest $request): JsonResponse
    {
        $data = $request->validated();
        $shift = ProductionShift::from($data['shift']);
        $total = $shift->minutes() * $data['headcount'];

        $slot = ProductionSlot::create([
            'date' => $data['date'],
            'shift' => $shift->value,
            'headcount' => $data['headcount'],
            'status' => $data['status'] ?? ProductionSlotStatus::Open->value,
            'total_capacity' => $total,
            'critical_capacity' => (int) round($total * (float) config('production.critical_rate')),
            'consumed_capacity' => 0,
        ]);

        return ApiResponse::success(['slot' => new ProductionSlotResource($slot)]);
    }

    public function update(UpdateProductionSlotRequest $request, ProductionSlot $productionSlot): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['headcount'])) {
            $total = $productionSlot->shift->minutes() * $data['headcount'];
            $data['total_capacity'] = $total;
            $data['critical_capacity'] = (int) round($total * (float) config('production.critical_rate'));
        }

        $productionSlot->update($data);

        return ApiResponse::success(['slot' => new ProductionSlotResource($productionSlot)]);
    }
}
