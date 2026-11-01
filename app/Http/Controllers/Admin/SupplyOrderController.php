<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\DeliverSupplyOrderAction;
use App\Actions\Supply\AcceptSupplyOrderAction;
use App\Actions\Supply\ApproveSupplyOrderRequestAction;
use App\Actions\Supply\RecordSupplyOrderPaymentAction;
use App\Actions\Supply\RejectSupplyOrderRequestAction;
use App\Actions\Supply\RejectSupplyOrderStageAction;
use App\Actions\Supply\SubmitSupplyOrderRequestAction;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ApproveSupplyComponentDesignRequest;
use App\Http\Requests\Production\ApproveSupplyComponentRequest;
use App\Http\Requests\Production\DeliverSupplyOrderRequest;
use App\Http\Requests\Production\RecordSupplyOrderPaymentRequest;
use App\Http\Requests\Production\RejectSupplyOrderRequestRequest;
use App\Http\Requests\Production\RejectSupplyOrderStageRequest;
use App\Http\Requests\Production\StoreSupplyOrderRequest;
use App\Http\Requests\Production\SubmitSupplyOrderRequestRequest;
use App\Http\Requests\Production\UpdateSupplyOrderRequest;
use App\Http\Requests\Production\UpdateSupplyOrderStageRequest;
use App\Http\Resources\SupplyOrderResource;
use App\Models\InvoiceItemComponent;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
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

        $orders = DB::transaction(function () use ($data, $warehouseId) {
            $orders = [];

            foreach ($data['items'] as $item) {
                $component = InvoiceItemComponent::create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'ordered_quantity' => $item['quantity'],
                ]);

                $order = SupplyOrder::create([
                    'supplier_id' => $data['supplier_id'],
                    'warehouse_id' => $warehouseId,
                    'invoice_item_component_id' => $component->id,
                    'status' => SupplyOrderStatus::Ordered->value,
                    'ordered_at' => now(),
                    'created_by' => auth('admin-api')->id(),
                ]);

                $component->update(['supply_order_id' => $order->id]);

                DB::table('product_supplier')
                    ->where('product_id', $item['product_id'])
                    ->where('supplier_id', $data['supplier_id'])
                    ->increment('used_capacity', $item['quantity']);

                $orders[] = $order;
            }

            return $orders;
        });

        return ApiResponse::success([
            'supply_orders' => SupplyOrderResource::collection(
                collect($orders)->map(fn (SupplyOrder $order) => $order->load($this->relations())),
            ),
        ]);
    }

    /**
     * Update the settlement & credit fields (تسویه و اعتبار).
     */
    public function update(UpdateSupplyOrderRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $supplyOrder->update($request->validated());

        return $this->respond($supplyOrder);
    }

    /**
     * Update one workflow stage.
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

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier accepts the order (moves `buying` to in progress).
     */
    public function accept(SupplyOrder $supplyOrder): JsonResponse
    {
        (new AcceptSupplyOrderAction)->execute($supplyOrder);

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier submits the invoice + amount (one action) → waits for finance.
     */
    public function submitRequest(SubmitSupplyOrderRequestRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        (new SubmitSupplyOrderRequestAction)->execute($supplyOrder, $request->validated());

        return $this->respond($supplyOrder);
    }

    /**
     * Finance approves a supplier request (completes `buying`).
     */
    public function approveRequest(SupplyOrder $supplyOrder, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $this->assertRequestBelongs($supplyOrder, $supplyOrderRequest);

        (new ApproveSupplyOrderRequestAction)->execute($supplyOrder, $supplyOrderRequest, auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * Finance rejects a supplier request.
     */
    public function rejectRequest(RejectSupplyOrderRequestRequest $request, SupplyOrder $supplyOrder, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $this->assertRequestBelongs($supplyOrder, $supplyOrderRequest);

        $data = $request->validated();

        (new RejectSupplyOrderRequestAction)->execute(
            $supplyOrder,
            $supplyOrderRequest,
            (int) $data['rejection_reason_id'],
            $data['rejection_notes'] ?? null,
        );

        return $this->respond($supplyOrder);
    }

    /**
     * Finance records a payment to the supplier.
     */
    public function recordPayment(RecordSupplyOrderPaymentRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        (new RecordSupplyOrderPaymentAction)->execute($supplyOrder, $request->validated(), auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier rejects the order at a given stage (logged with the state).
     */
    public function rejectStage(RejectSupplyOrderStageRequest $request, SupplyOrder $supplyOrder, string $stage): JsonResponse
    {
        $key = SupplyOrderStageKey::tryFrom($stage);
        abort_unless($key !== null, 404);

        $data = $request->validated();

        (new RejectSupplyOrderStageAction)->execute(
            $supplyOrder,
            $key,
            (int) $data['rejection_reason_id'],
            $data['notes'] ?? null,
            auth('admin-api')->id(),
        );

        return $this->respond($supplyOrder);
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

        return $this->respond($order);
    }

    /**
     * Step 1 of supplier approval: review the design files.
     */
    public function approveDesign(ApproveSupplyComponentDesignRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertComponentBelongs($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];

        $component->update([
            'supplier_design_approved' => $approved,
            'design_review_needed' => ! $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order_design',
        ]);

        return $this->respond($supplyOrder);
    }

    /**
     * Step 2 of supplier approval: approve/reject the supply line itself.
     */
    public function approve(ApproveSupplyComponentRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertComponentBelongs($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];

        $component->update([
            'supplier_approved' => $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order',
        ]);

        return $this->respond($supplyOrder);
    }

    protected function respond(SupplyOrder $order): JsonResponse
    {
        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($order->load($this->relations())),
        ]);
    }

    protected function assertComponentBelongs(SupplyOrder $order, InvoiceItemComponent $component): void
    {
        abort_unless($component->supply_order_id === $order->id, 404);
    }

    protected function assertRequestBelongs(SupplyOrder $order, SupplyOrderRequest $request): void
    {
        abort_unless($request->supply_order_id === $order->id, 404);
    }

    /**
     * @return array<int, string>
     */
    protected function relations(): array
    {
        return [
            'supplier', 'warehouse', 'stages', 'invoiceMedia',
            'component.product.parent', 'component.product.category', 'component.product.parent.category',
            'component.product.unitOfMeasure', 'component.substitutedProduct', 'component.invoiceItem.invoice',
            'latestRequest.invoiceMedia', 'requests.invoiceMedia', 'payments', 'rejections',
        ];
    }
}
