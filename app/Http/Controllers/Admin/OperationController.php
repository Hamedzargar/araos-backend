<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Operation\DeactivateOperationGroupAction;
use App\Enums\OperationDeactivationBehavior;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operation\BulkUpdateOperationPriceRequest;
use App\Http\Requests\Operation\DeactivateOperationGroupRequest;
use App\Http\Requests\Operation\StoreOperationGroupRequest;
use App\Http\Requests\Operation\StoreOperationRequest;
use App\Http\Requests\Operation\UpdateOperationRequest;
use App\Http\Resources\OperationGroupResource;
use App\Http\Resources\OperationResource;
use App\Models\Operation;
use App\Models\OperationGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OperationController extends Controller
{
    // ------------------------------------------------------------------
    // Operations
    // ------------------------------------------------------------------

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Operation::class);

        $operations = $this->scopeFor(Operation::query(), Operation::class)
            ->with('group')
            ->when($request->filled('operation_group_id'), fn ($q) => $q->where('operation_group_id', $request->operation_group_id))
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return OperationResource::collection($operations);
    }

    public function store(StoreOperationRequest $request): JsonResponse
    {
        $this->authorize('create', Operation::class);

        $operation = Operation::create([
            'name' => $request->name,
            'operation_group_id' => $request->operation_group_id,
            'price' => $request->price,
            'is_active' => $request->boolean('is_active', true),
            'last_price_updated_at' => now(),
        ]);

        return response()->json([
            'message' => 'عملیات ایجاد شد',
            'operation' => new OperationResource($operation->load('group')),
        ], 201);
    }

    public function update(UpdateOperationRequest $request, Operation $operation): JsonResponse
    {
        $this->authorize('update', $operation);

        $data = $request->validated();

        if (array_key_exists('price', $data)) {
            $data['last_price_updated_at'] = now();
        }

        $operation->update($data);

        return response()->json([
            'message' => 'عملیات به‌روزرسانی شد',
            'operation' => new OperationResource($operation->load('group')),
        ]);
    }

    public function destroy(Operation $operation): JsonResponse
    {
        $this->authorize('delete', $operation);

        $operation->delete();

        return response()->json(['message' => 'عملیات حذف شد']);
    }

    // ------------------------------------------------------------------
    // Operation Groups
    // ------------------------------------------------------------------

    public function groups(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', OperationGroup::class);

        $groups = OperationGroup::with('operations')
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return OperationGroupResource::collection($groups);
    }

    public function storeGroup(StoreOperationGroupRequest $request): JsonResponse
    {
        $this->authorize('create', OperationGroup::class);

        $group = OperationGroup::create($request->validated());

        return response()->json([
            'message' => 'گروه عملیات ایجاد شد',
            'group' => new OperationGroupResource($group),
        ], 201);
    }

    public function bulkUpdatePrice(BulkUpdateOperationPriceRequest $request): JsonResponse
    {
        $this->authorize('bulkUpdatePrice', Operation::class);

        $query = Operation::where('operation_group_id', $request->operation_group_id);

        if ($request->filled('operation_ids')) {
            $query->whereIn('id', $request->operation_ids);
        }

        $price = (float) $request->price;

        $operations = $query->get();

        foreach ($operations as $operation) {
            $newPrice = match ($request->adjustment_type) {
                'set' => $price,
                'increase_percent' => (float) $operation->price * (1 + $price / 100),
                'decrease_percent' => (float) $operation->price * (1 - $price / 100),
                'increase_flat' => (float) $operation->price + $price,
                'decrease_flat' => max(0, (float) $operation->price - $price),
            };

            $operation->update([
                'price' => round($newPrice, 2),
                'last_price_updated_at' => now(),
            ]);
        }

        return response()->json([
            'message' => 'قیمت عملیات‌ها به‌صورت گروهی به‌روزرسانی شد',
            'updated' => $operations->count(),
        ]);
    }

    public function deactivateGroup(DeactivateOperationGroupRequest $request, OperationGroup $group): JsonResponse
    {
        $this->authorize('delete', $group);

        $behavior = OperationDeactivationBehavior::from($request->behavior);

        $summary = (new DeactivateOperationGroupAction)->execute(
            $group,
            $behavior,
            $request->input('category_ids', []),
            $request->input('product_ids', [])
        );

        return response()->json([
            'message' => 'گروه عملیات غیرفعال شد',
            'summary' => $summary,
        ]);
    }
}
