<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Supply\CreateOperationDecisionAction;
use App\Actions\Supply\ListOperationShiftsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\StoreOperationDecisionRequest;
use App\Http\Resources\OperationDecisionResource;
use App\Models\OperationDecision;
use App\Models\ProductionBatch;
use App\Models\SupplyOrder;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OperationDecisionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $decisions = OperationDecision::query()
            ->with(['supplier', 'productionSlot', 'delayedSupplyOrder', 'delayedSupplyOrders', 'delayedBatch', 'delayedBatches'])
            ->when($request->filled('invoice_id'), fn ($query) => $query->where('invoice_id', $request->integer('invoice_id')))
            ->when($request->filled('delay_cause'), fn ($query) => $query->where('delay_cause', $request->string('delay_cause')))
            ->when($request->filled('status'), function ($query) use ($request) {
                match ($request->string('status')->toString()) {
                    'pending' => $query->whereNull('decided_at'),
                    'completed' => $query->whereNotNull('decided_at'),
                    default => $query,
                };
            })
            ->latest('id')
            ->paginate($request->integer('per_page', 20));

        return OperationDecisionResource::collection($decisions);
    }

    // sady: آمار وضعیت تصمیم‌ها برای کارت‌های صفحه
    public function stats(): JsonResponse
    {
        $total = OperationDecision::query()->count();
        $pending = OperationDecision::query()->whereNull('decided_at')->count();

        return ApiResponse::success([
            'total' => $total,
            'pending' => $pending,
            'completed' => $total - $pending,
        ]);
    }

    public function shiftsForSupplyOrder(Request $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $data = (new ListOperationShiftsAction)->execute(
            $supplyOrder,
            $request->string('supply_decision', 'same')->toString(),
            $request->filled('supplier_id') ? $request->integer('supplier_id') : null,
        );

        return ApiResponse::success($data);
    }

    public function shiftsForProductionBatch(Request $request, ProductionBatch $productionBatch): JsonResponse
    {
        $data = (new ListOperationShiftsAction)->execute(
            $productionBatch,
            $request->string('supply_decision', 'same')->toString(),
            $request->filled('supplier_id') ? $request->integer('supplier_id') : null,
        );

        return ApiResponse::success($data);
    }

    public function storeForSupplyOrder(
        StoreOperationDecisionRequest $request,
        SupplyOrder $supplyOrder,
    ): JsonResponse {
        $decision = (new CreateOperationDecisionAction)->execute(
            $supplyOrder,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'operation_decision' => new OperationDecisionResource($decision),
        ]);
    }

    public function storeForProductionBatch(
        StoreOperationDecisionRequest $request,
        ProductionBatch $productionBatch,
    ): JsonResponse {
        $decision = (new CreateOperationDecisionAction)->execute(
            $productionBatch,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'operation_decision' => new OperationDecisionResource($decision),
        ]);
    }
}
