<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\DeliverSupplyOrderAction;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ApproveSupplyComponentDesignRequest;
use App\Http\Requests\Production\ApproveSupplyComponentRequest;
use App\Http\Requests\Production\DeliverSupplyOrderRequest;
use App\Http\Requests\Production\StoreSupplyOrderRequest;
use App\Http\Requests\Production\UpdateSupplyOrderRequest;
use App\Http\Requests\Production\UpdateSupplyOrderStageRequest;
use App\Http\Resources\SupplyOrderResource;
use App\Models\InvoiceItemComponent;
use App\Models\SupplyOrder;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplyOrderController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $orders = SupplyOrder::query()
            ->with($this->relations())
            ->withCount('components')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('invoice_id'), fn ($q) => $q->where('invoice_id', $request->integer('invoice_id')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return SupplyOrderResource::collection($orders)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($orders), ['metrics' => $this->metrics()]),
        ]);
    }

    /**
     * Cartable stats, derived from the workflow stages.
     *
     * @return array<string, int>
     */
    protected function metrics(): array
    {
        $buying = fn ($status) => fn ($q) => $q->where('key', SupplyOrderStageKey::Buying->value)->where('status', $status);
        $settled = fn ($q) => $q->where('key', SupplyOrderStageKey::FinalSettlement->value)->where('status', SupplyOrderStageStatus::Done->value);

        return [
            'new' => SupplyOrder::whereHas('stages', $buying(SupplyOrderStageStatus::Pending->value))->count(),
            'in_progress' => SupplyOrder::whereHas('stages', $buying(SupplyOrderStageStatus::InProgress->value))->count(),
            'awaiting_supplier' => SupplyOrder::whereHas('stages', $buying(SupplyOrderStageStatus::Done->value))
                ->whereDoesntHave('stages', $settled)
                ->count(),
            'completed' => SupplyOrder::whereHas('stages', $settled)->count(),
        ];
    }

    public function show(SupplyOrder $supplyOrder): JsonResponse
    {
        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    public function store(StoreSupplyOrderRequest $request): JsonResponse
    {
        $data = $request->validated();
        $warehouseId = $data['warehouse_id'] ?? Warehouse::main()?->id;

        if (! $warehouseId) {
            throw ValidationException::withMessages(['warehouse_id' => 'انبار اصلی تعریف نشده است.']);
        }

        $order = DB::transaction(function () use ($data, $warehouseId) {
            $order = SupplyOrder::create([
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $warehouseId,
                'status' => SupplyOrderStatus::Ordered->value,
                'ordered_at' => now(),
                'created_by' => auth('admin-api')->id(),
            ]);

            foreach ($data['items'] as $item) {
                $order->components()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'ordered_quantity' => $item['quantity'],
                ]);

                DB::table('product_supplier')
                    ->where('product_id', $item['product_id'])
                    ->where('supplier_id', $data['supplier_id'])
                    ->increment('used_capacity', $item['quantity']);
            }

            return $order;
        });

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($order->load($this->relations())),
        ]);
    }

    /**
     * Update the settlement & credit fields (تسویه و اعتبار).
     */
    public function update(UpdateSupplyOrderRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $supplyOrder->update($request->validated());

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    /**
     * Update one workflow stage (buying / warehouse_delivery / warehouse_approval /
     * invoice_upload / final_settlement).
     */
    public function updateStage(UpdateSupplyOrderStageRequest $request, SupplyOrder $supplyOrder, string $stage): JsonResponse
    {
        $key = SupplyOrderStageKey::tryFrom($stage);
        abort_unless($key !== null, 404);

        $data = $request->validated();
        $status = SupplyOrderStageStatus::from($data['status']);

        $row = $supplyOrder->stages()->firstOrCreate(['key' => $key->value]);

        $row->update([
            'status' => $status->value,
            'notes' => $data['notes'] ?? $row->notes,
            'started_at' => $status === SupplyOrderStageStatus::InProgress ? ($row->started_at ?? now()) : $row->started_at,
            'completed_at' => $status === SupplyOrderStageStatus::Done ? ($row->completed_at ?? now()) : null,
            'rejected_at' => $status === SupplyOrderStageStatus::Rejected ? ($row->rejected_at ?? now()) : null,
        ]);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    public function deliver(DeliverSupplyOrderRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $deliveries = collect($request->validated()['items'] ?? [])
            ->pluck('delivered_quantity', 'id')
            ->all();

        $order = (new DeliverSupplyOrderAction)->execute($supplyOrder, $deliveries, auth('admin-api')->id());

        $order->stages()
            ->where('key', SupplyOrderStageKey::WarehouseDelivery->value)
            ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($order->load($this->relations())),
        ]);
    }

    /**
     * Step 1 of supplier approval: review the design files. A rejection sends
     * the component back to design (`design_review_needed = true`).
     */
    public function approveDesign(ApproveSupplyComponentDesignRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertBelongs($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];

        $component->update([
            'supplier_design_approved' => $approved,
            'design_review_needed' => ! $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order_design',
        ]);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    /**
     * Step 2 of supplier approval: approve/reject the supply line itself.
     */
    public function approve(ApproveSupplyComponentRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertBelongs($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];

        $component->update([
            'supplier_approved' => $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order',
        ]);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    protected function assertBelongs(SupplyOrder $order, InvoiceItemComponent $component): void
    {
        abort_unless($component->supply_order_id === $order->id, 404);
    }

    /**
     * @return array<int, string>
     */
    protected function relations(): array
    {
        return [
            'supplier', 'warehouse', 'stages', 'invoiceMedia',
            'components.product.parent', 'components.product.category', 'components.product.parent.category',
            'components.product.unitOfMeasure', 'components.substitutedProduct', 'components.invoiceItem.invoice',
        ];
    }
}
