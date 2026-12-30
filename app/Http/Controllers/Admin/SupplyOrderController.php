<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Supply\AcceptSupplyOrderAction;
use App\Actions\Supply\ApproveSupplyOrderPaymentAction;
use App\Actions\Supply\ApproveSupplyOrderRequestAction;
use App\Actions\Supply\CancelSupplyOrderAction;
use App\Actions\Supply\CreateSupplyOrderAction;
use App\Actions\Supply\CreateSupplyOrderPaymentRequestAction;
use App\Actions\Supply\DelaySupplyOrderAction;
use App\Actions\Supply\RecordSupplyOrderPaymentAction;
use App\Actions\Supply\RecordWarehouseApprovalAction;
use App\Actions\Supply\RejectSupplyOrderPaymentOrderAction;
use App\Actions\Supply\RejectSupplyOrderRequestAction;
use App\Actions\Supply\RejectSupplyOrderStageAction;
use App\Actions\Supply\ReSourceSupplyOrderAction;
use App\Actions\Supply\SetSupplyOrderFinanceRequirementAction;
use App\Actions\Supply\SetSupplyOrderPromisedDeliveryDateAction;
use App\Actions\Supply\SplitSupplyOrderAction;
use App\Actions\Supply\SubmitSupplyOrderRequestAction;
use App\Actions\Supply\UpdateDelayedSupplyOrderReceiptAction;
use App\Actions\Supply\UpdateSupplyOrderPaymentRequestFromUploadAction;
use App\Actions\Supply\UpdateSupplyOrderPaymentRequestReceiptAction;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ApproveSupplyComponentDesignRequest;
use App\Http\Requests\Production\ApproveSupplyComponentRequest;
use App\Http\Requests\Production\DecideSupplyOrderIssueRequest;
use App\Http\Requests\Production\DelaySupplyOrderRequest;
use App\Http\Requests\Production\RecordSupplyOrderPaymentRequest;
use App\Http\Requests\Production\RejectSupplyOrderRequestRequest;
use App\Http\Requests\Production\RejectSupplyOrderStageRequest;
use App\Http\Requests\Production\SetSupplyOrderDeliveryDateRequest;
use App\Http\Requests\Production\StoreSupplyOrderRequest;
use App\Http\Requests\Production\SubmitSupplyOrderRequestRequest;
use App\Http\Requests\Production\UpdateSupplyOrderRequest;
use App\Http\Requests\Production\UpdateSupplyOrderStageRequest;
use App\Http\Requests\Production\WarehouseApproveSupplyOrderRequest;
use App\Http\Requests\Supply\RejectSupplyOrderPaymentOrderRequest;
use App\Http\Requests\Supply\SetSupplyOrderFinanceRequirementRequest;
use App\Http\Requests\Supply\StoreSupplyOrderPaymentRequestRequest;
use App\Http\Requests\Supply\UpdateDelayedSupplyOrderReceiptRequest;
use App\Http\Requests\Supply\UpdateSupplyOrderPaymentRequestReceiptRequest;
use App\Http\Resources\SupplyOrderRequestResource;
use App\Http\Resources\SupplyOrderResource;
use App\Models\Admin;
use App\Models\InvoiceItemComponent;
use App\Models\Product;
use App\Models\RejectionReason;
use App\Models\Supplier;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Models\Warehouse;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplyAccess;
use App\Support\SupplyOrderStageState;
use App\Support\SupplyOrderWorkflow;
use App\Support\WarehouseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SupplyOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SupplyOrder::class);

        $actor = $request->user();

        $overallStatuses = collect(explode(',', (string) $request->input('overall_status')))
            ->map(fn ($value) => trim($value))
            ->filter()
            ->values()
            ->all();

        $orders = SupplyAccess::scopeSupplyOrders(SupplyOrder::query(), $actor)
            ->with($this->relations())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', $request->integer('supplier_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->when($request->filled('invoice_id'), fn ($q) => $q->where('invoice_id', $request->integer('invoice_id')))
            ->when($request->filled('label'), fn ($q) => $q->ofLabel($request->string('label')->toString()))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = trim((string) $request->input('search'));
                if ($search === '') {
                    return;
                }
                $like = "%{$search}%";
                $q->where(function ($q) use ($search, $like) {
                    $q->whereHas('supplier', fn ($s) => $s->where('name', 'like', $like)->orWhere('legal_name', 'like', $like))
                        ->orWhereHas('component.product', fn ($p) => $p->where('name', 'like', $like))
                        ->orWhereHas('warehouse', fn ($w) => $w->where('name', 'like', $like));
                    if (ctype_digit($search)) {
                        $q->orWhere('id', (int) $search);
                    }
                });
            })
            ->when($request->filled('stage'), function ($q) use ($request) {
                $stage = $request->input('stage');
                $stageStatus = $request->input('stage_status');

                $q->whereHas('stages', function ($s) use ($stage, $stageStatus) {
                    $s->where('key', $stage);

                    if ($stageStatus !== null) {
                        $s->where('status', $stageStatus);
                    } else {
                        $s->where('status', '!=', SupplyOrderStageStatus::Done->value);
                    }
                });
            })
            ->when(! $request->filled('stage') && $request->filled('stage_status'), function ($q) use ($request) {
                $q->whereHas('stages', fn ($s) => $s->where('status', $request->input('stage_status')));
            })
            ->when($request->filled('warehouse_status'), fn ($q) => $q->where('warehouse_status', $request->input('warehouse_status')))
            ->when($request->filled('finance_status'), fn ($q) => $q->where('finance_status', $request->input('finance_status')))
            ->when($request->filled('request_status'), fn ($q) => $q->whereHas('latestRequest', fn ($r) => $r->where('status', $request->input('request_status'))))
            ->when($request->filled('payment_order_status'), fn ($q) => $q->whereHas('paymentOrders', fn ($p) => $p->where('status', $request->input('payment_order_status'))))
            ->when($request->boolean('awaiting_warehouse_approval'), fn ($q) => $q
                ->whereNotNull('promised_delivery_date')
                ->whereNull('warehouse_status'))
            ->when($overallStatuses !== [], function ($q) use ($overallStatuses) {
                $matchingIds = (clone $q)
                    ->with(['stages', 'component', 'latestRequest.paymentOrders', 'requests', 'paymentOrders'])
                    ->get()
                    ->filter(fn (SupplyOrder $order) => in_array($this->overallStatusOf($order), $overallStatuses, true))
                    ->pluck('id')
                    ->all();

                $q->whereIn('id', $matchingIds === [] ? [0] : $matchingIds);
            })
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            SupplyOrderResource::collection($orders),
            array_merge(ApiResponse::paginationMeta($orders), ['metrics' => $this->metrics($actor)]),
        );
    }

    /**
     * Warehouse incoming queue: supply orders whose warehouse delivery date is
     * set. Cards show the overall counts per warehouse state; the list is
     * filtered by `warehouse_status`.
     */
    public function warehouseIncoming(Request $request): JsonResponse
    {
        $data = $request->validate([
            'warehouse_status' => ['nullable', Rule::in(['all', 'incoming', 'accepted', 'accepted_with_issues', 'rejected'])],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = SupplyOrder::query()
            ->whereNotNull('promised_delivery_date')
            ->where('status', '!=', SupplyOrderStatus::Cancelled->value)
            ->when(isset($data['warehouse_id']), fn ($q) => $q->where('warehouse_id', (int) $data['warehouse_id']))
            ->when(isset($data['supplier_id']), fn ($q) => $q->where('supplier_id', (int) $data['supplier_id']))
            ->when(isset($data['search']), fn ($q) => $q->where(function ($q) use ($data) {
                $q->whereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$data['search']}%"))
                    ->orWhereHas('component.product', fn ($p) => $p->where('name', 'like', "%{$data['search']}%"))
                    ->orWhereHas('invoice', fn ($i) => $i->where('pre_invoice_code', 'like', "%{$data['search']}%")->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$data['search']}%"]));
            }));

        $actor = $request->user();

        if ($actor instanceof Admin) {
            $base = WarehouseAccess::scopeWarehouseSupplyOrders($base, $actor);
        }

        $status = $data['warehouse_status'] ?? 'all';

        $orders = (clone $base)
            ->when($status === 'incoming', fn ($q) => $q->whereNull('warehouse_status'))
            ->when(in_array($status, ['accepted', 'accepted_with_issues', 'rejected'], true), fn ($q) => $q->where('warehouse_status', $status))
            ->with($this->relations())
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 15));

        $metrics = [
            'all' => (clone $base)->count(),
            'incoming' => (clone $base)->whereNull('warehouse_status')->count(),
            'accepted' => (clone $base)->where('warehouse_status', SupplyOrderWarehouseStatus::Accepted->value)->count(),
            'accepted_with_issues' => (clone $base)->where('warehouse_status', SupplyOrderWarehouseStatus::AcceptedWithIssues->value)->count(),
            'rejected' => (clone $base)->where('warehouse_status', SupplyOrderWarehouseStatus::Rejected->value)->count(),
        ];

        return ApiResponse::success(
            SupplyOrderResource::collection($orders),
            array_merge(
                ApiResponse::paginationMeta($orders),
                ['warehouse_status' => $status, 'metrics' => $metrics],
            ),
        );
    }

    /**
     * Cartable stats, derived from the workflow stages.
     *
     * @return array<string, int>
     */
    protected function metrics(Admin $actor): array
    {
        $base = SupplyAccess::scopeSupplyOrders(SupplyOrder::query(), $actor);
        $buying = fn ($status) => fn ($q) => $q->where('key', SupplyOrderStageKey::Buying->value)->where('status', $status);
        $settled = fn ($q) => $q->where('key', SupplyOrderStageKey::FinalSettlement->value)->where('status', SupplyOrderStageStatus::Done->value);

        $overallStatuses = SupplyAccess::scopeSupplyOrders(SupplyOrder::query(), $actor)
            ->with(['stages', 'component', 'latestRequest.paymentOrders', 'requests', 'paymentOrders'])
            ->get()
            ->map(fn (SupplyOrder $order) => $this->overallStatusOf($order));

        return [
            'new' => (clone $base)->whereHas('stages', $buying(SupplyOrderStageStatus::Pending->value))->count(),
            'in_progress' => (clone $base)->whereHas('stages', $buying(SupplyOrderStageStatus::InProgress->value))->count(),
            'awaiting_supplier' => (clone $base)->whereHas('stages', $buying(SupplyOrderStageStatus::Done->value))
                ->whereDoesntHave('stages', $settled)
                ->count(),
            'awaiting_warehouse_approval' => (clone $base)
                ->whereNotNull('promised_delivery_date')
                ->whereNull('warehouse_status')
                ->count(),
            'completed' => (clone $base)->whereHas('stages', $settled)->count(),
            // sady: شمارش کارت‌های وضعیت بالای لیست سفارش‌های تامین
            'all' => $overallStatuses->count(),
            'pending' => $overallStatuses->filter(fn ($status) => $status === 'pending')->count(),
            'awaiting_design' => $overallStatuses->filter(fn ($status) => in_array($status, ['awaiting_design', 'awaiting_supplier_design'], true))->count(),
            'awaiting_warehouse_receipt' => $overallStatuses->filter(fn ($status) => $status === 'awaiting_warehouse_receipt')->count(),
            'cancelled' => $overallStatuses->filter(fn ($status) => $status === 'cancelled')->count(),
        ];
    }

    /**
     * sady: وضعیت کلی مشتق‌شده با همان منطق SupplyOrderResource تا فیلتر و
     * بج لیست هیچ‌وقت از هم جدا نشوند.
     */
    protected function overallStatusOf(SupplyOrder $order): string
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            return 'cancelled';
        }

        $stage = (new SupplyOrderWorkflow)->current($order);

        if ($stage === null) {
            return 'completed';
        }

        return SupplyOrderStageState::for($order, $stage)['state'];
    }

    public function show(SupplyOrder $supplyOrder): JsonResponse
    {
        $this->authorize('view', $supplyOrder);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($supplyOrder->load($this->relations())),
        ]);
    }

    public function store(StoreSupplyOrderRequest $request): JsonResponse
    {
        $this->authorize('create', SupplyOrder::class);

        $data = $request->validated();
        $supplier = Supplier::find($data['supplier_id']);

        if ($supplier && ! SupplyAccess::canActOnSupplier($request->user(), $supplier)) {
            abort(403, 'شما به این تامین‌کننده دسترسی ندارید.');
        }

        $explicitWarehouseId = $data['warehouse_id'] ?? null;
        $mainWarehouseId = Warehouse::main()?->id;

        $orders = DB::transaction(function () use ($data, $explicitWarehouseId, $mainWarehouseId) {
            $orders = [];

            foreach ($data['items'] as $item) {
                // Explicit warehouse wins; otherwise route each product to its
                // own default warehouse (depot when assigned, main otherwise).
                $warehouseId = $explicitWarehouseId
                    ?? Product::find($item['product_id'])?->destinationWarehouse()?->id
                    ?? $mainWarehouseId;

                if (! $warehouseId) {
                    throw ValidationException::withMessages(['warehouse_id' => 'انبار مقصد کالا تعریف نشده است.']);
                }

                $orders[] = (new CreateSupplyOrderAction)->execute(
                    (int) $item['product_id'],
                    (int) $item['quantity'],
                    (int) $data['supplier_id'],
                    (int) $warehouseId,
                    null,
                    auth('admin-api')->id(),
                );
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
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);

        $supplyOrder->update($request->validated());
        (new UpdateSupplyOrderPaymentRequestFromUploadAction)->execute($supplyOrder);
        $supplyOrder->syncInvoiceUploadStage();
        $supplyOrder->syncFinalSettlementStage();

        return $this->respond($supplyOrder);
    }

    /**
     * Update one workflow stage.
     */
    public function updateStage(UpdateSupplyOrderStageRequest $request, SupplyOrder $supplyOrder, string $stage): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);

        $key = SupplyOrderStageKey::tryFrom($stage);
        abort_unless($key !== null, 404);

        $data = $request->validated();
        $status = SupplyOrderStageStatus::from($data['status']);

        if ($status === SupplyOrderStageStatus::Rejected) {
            throw ValidationException::withMessages([
                'status' => 'برای رد مرحله از endpoint اختصاصی reject استفاده کنید.',
            ]);
        }

        $existingRow = $supplyOrder->stages()->where('key', $key->value)->first();

        if ($existingRow?->status === SupplyOrderStageStatus::Rejected) {
            throw ValidationException::withMessages([
                'stage' => 'مرحله رد شده قابل تغییر نیست.',
            ]);
        }

        $workflow = new SupplyOrderWorkflow;
        $workflow->assertCurrent($supplyOrder, $key);
        $workflow->assertPreviousDone($supplyOrder, $key);

        if ($status === SupplyOrderStageStatus::Done) {
            $this->assertStageCompletion($supplyOrder, $key);
        }

        $row = $supplyOrder->stages()->firstOrCreate(['key' => $key->value]);

        $row->update([
            'status' => $status->value,
            'notes' => $data['notes'] ?? $row->notes,
            'started_at' => $status === SupplyOrderStageStatus::InProgress ? ($row->started_at ?? now()) : $row->started_at,
            'completed_at' => $status === SupplyOrderStageStatus::Done ? ($row->completed_at ?? now()) : null,
            'rejected_at' => $status === SupplyOrderStageStatus::Rejected ? ($row->rejected_at ?? now()) : null,
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('supply.officer', 'supply.printed-officer', 'supply.manager', 'supply.printed-manager'),
            NotificationCatalog::supplyOrderStageChanged($supplyOrder, $key->value, $actor),
            $actor,
        );

        return $this->respond($supplyOrder);
    }

    protected function assertStageCompletion(SupplyOrder $order, SupplyOrderStageKey $key): void
    {
        $workflow = new SupplyOrderWorkflow;

        match ($key) {
            SupplyOrderStageKey::Buying => $this->assertBuyingComplete($order, $workflow),
            SupplyOrderStageKey::WarehouseDelivery => $this->assertDeliveryRecorded($order),
            SupplyOrderStageKey::WarehouseApproval => $this->assertWarehouseApproved($order),
            SupplyOrderStageKey::InvoiceUpload => $this->assertInvoiceUploaded($order, $workflow),
            SupplyOrderStageKey::FinalSettlement => $this->assertFinalSettlementDerived(),
        };
    }

    protected function assertFinalSettlementDerived(): void
    {
        throw ValidationException::withMessages([
            'stage' => 'تسویه نهایی به صورت خودکار با تایید و پرداخت کامل دستورهای پرداخت انجام می‌شود و قابل تکمیل دستی نیست.',
        ]);
    }

    protected function assertBuyingComplete(SupplyOrder $order, SupplyOrderWorkflow $workflow): void
    {
        $order->loadMissing('component');
        $component = $order->component;

        if ($component) {
            $workflow->assertDesignApproved($order, $component);
            $workflow->assertFeasibilityApproved($order);
        }

        $workflow->assertFinanceApproved($order);
        $workflow->assertPaymentApproved($order);
    }

    protected function assertDeliveryRecorded(SupplyOrder $order): void
    {
        if ($order->promised_delivery_date === null) {
            throw ValidationException::withMessages([
                'stage' => 'ابتدا باید تاریخ تحویل توسط تامین‌کننده اعلام شود.',
            ]);
        }
    }

    protected function assertWarehouseApproved(SupplyOrder $order): void
    {
        if ($order->warehouse_status === null) {
            throw ValidationException::withMessages([
                'stage' => 'ابتدا تایید انبار باید ثبت شود.',
            ]);
        }
    }

    protected function assertInvoiceUploaded(SupplyOrder $order, SupplyOrderWorkflow $workflow): void
    {
        if ($order->settlement_method === 'cash') {
            return;
        }

        if ($order->invoice_media_id === null) {
            throw ValidationException::withMessages([
                'stage' => 'ابتدا فاکتور خرید باید بارگذاری شود.',
            ]);
        }
    }

    /**
     * The supplier accepts the order (moves `buying` to in progress).
     */
    public function accept(SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);

        (new AcceptSupplyOrderAction)->execute($supplyOrder);

        return $this->respond($supplyOrder);
    }

    public function setFinanceRequirement(SetSupplyOrderFinanceRequirementRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SupplyOrderWorkflow)->assertFeasibilityApproved($supplyOrder);

        $order = (new SetSupplyOrderFinanceRequirementAction)->execute(
            $supplyOrder,
            (bool) $request->validated()['requires_finance_approval'],
            auth('admin-api')->id(),
        );

        return $this->respond($order);
    }

    public function createPaymentRequest(StoreSupplyOrderPaymentRequestRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SupplyOrderWorkflow)->assertFeasibilityApproved($supplyOrder);

        $paymentRequest = (new CreateSupplyOrderPaymentRequestAction)->execute(
            $supplyOrder,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource(
                $paymentRequest->load($this->paymentRequestRelations()),
            ),
            'supply_order' => new SupplyOrderResource($supplyOrder->fresh($this->relations())),
        ]);
    }

    public function updatePaymentRequestReceipt(UpdateSupplyOrderPaymentRequestReceiptRequest $request, SupplyOrder $supplyOrder, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        $this->assertRequestBelongs($supplyOrder, $supplyOrderRequest);

        $paymentRequest = (new UpdateSupplyOrderPaymentRequestReceiptAction)->execute(
            $supplyOrderRequest,
            $request->validated(),
        );

        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource(
                $paymentRequest->load($this->paymentRequestRelations()),
            ),
            'supply_order' => new SupplyOrderResource($supplyOrder->fresh($this->relations())),
        ]);
    }

    /**
     * Cash-mode delayed orders: upload a new receipt and replace the total amount.
     */
    public function updateDelayedReceipt(UpdateDelayedSupplyOrderReceiptRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new UpdateDelayedSupplyOrderReceiptAction)->execute($supplyOrder, $request->validated());

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier submits the invoice + amount (one action)  waits for finance.
     */
    public function submitRequest(SubmitSupplyOrderRequestRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SubmitSupplyOrderRequestAction)->execute($supplyOrder, $request->validated());

        return $this->respond($supplyOrder);
    }

    /**
     * Finance approves a supplier request (completes `buying`).
     */
    public function approveRequest(SupplyOrder $supplyOrder, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        $this->assertRequestBelongs($supplyOrder, $supplyOrderRequest);

        (new ApproveSupplyOrderRequestAction)->execute($supplyOrder, $supplyOrderRequest, auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * Finance rejects a supplier request.
     */
    public function rejectRequest(RejectSupplyOrderRequestRequest $request, SupplyOrder $supplyOrder, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        $this->assertRequestBelongs($supplyOrder, $supplyOrderRequest);

        $data = $request->validated();

        (new RejectSupplyOrderRequestAction)->execute(
            $supplyOrder,
            $supplyOrderRequest,
            (int) $data['rejection_reason_id'],
            $data['rejection_notes'] ?? null,
            auth('admin-api')->id(),
        );

        return $this->respond($supplyOrder);
    }

    /**
     * Finance records a payment to the supplier.
     */
    public function recordPayment(RecordSupplyOrderPaymentRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SupplyOrderWorkflow)->assertFinanceApproved($supplyOrder);

        (new RecordSupplyOrderPaymentAction)->execute($supplyOrder, $request->validated(), auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier rejects the order at a given stage (logged with the state).
     */
    public function rejectStage(RejectSupplyOrderStageRequest $request, SupplyOrder $supplyOrder, string $stage): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);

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

    /**
     * The supplier announces the date it will deliver on (warehouse readiness).
     */
    public function setDeliveryDate(SetSupplyOrderDeliveryDateRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SupplyOrderWorkflow)->assertBuyingComplete($supplyOrder);

        (new SetSupplyOrderPromisedDeliveryDateAction)->execute($supplyOrder, $request->validated(), auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier announces a delay (new supply date).
     */
    public function delay(DelaySupplyOrderRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new DelaySupplyOrderAction)->execute($supplyOrder, $request->validated(), auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * Warehouse approval: accept / accept with issues / reject entirely.
     */
    public function warehouseApprove(WarehouseApproveSupplyOrderRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        abort_unless(
            WarehouseAccess::canHandleIncoming($request->user(), $supplyOrder->warehouse),
            403,
        );

        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        (new SupplyOrderWorkflow)->assertBuyingComplete($supplyOrder);

        $deliveryStage = $supplyOrder->stages()
            ->where('key', SupplyOrderStageKey::WarehouseDelivery->value)
            ->first();

        if ($deliveryStage?->status === SupplyOrderStageStatus::Rejected) {
            throw ValidationException::withMessages([
                'stage' => 'مرحله تحویل به انبار رد شده است.',
            ]);
        }

        if ($supplyOrder->promised_delivery_date === null) {
            throw ValidationException::withMessages([
                'promised_delivery_date' => 'ابتدا تاریخ تحویل توسط تامین‌کننده اعلام شود.',
            ]);
        }

        (new RecordWarehouseApprovalAction)->execute($supplyOrder, $request->validated(), auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * Decide a missing/scrap order (split) or a fully-rejected order (re-source).
     */
    public function decideIssue(DecideSupplyOrderIssueRequest $request, SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);

        $data = $request->validated();

        if ($data['action'] === 'split') {
            (new SplitSupplyOrderAction)->execute($supplyOrder, $data, auth('admin-api')->id());
        } else {
            (new ReSourceSupplyOrderAction)->execute($supplyOrder, $data, auth('admin-api')->id());
        }

        return $this->respond($supplyOrder);
    }

    /**
     * Step 1 of supplier approval: review the design files.
     */
    public function approveDesign(ApproveSupplyComponentDesignRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        $this->assertComponentBelongs($supplyOrder, $component);
        (new SupplyOrderWorkflow)->assertDesignApproved($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];
        $reasonTitle = $approved
            ? null
            : RejectionReason::find($data['rejection_reason_id'] ?? null)?->title;

        $component->update([
            'supplier_design_approved' => $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_reason_title' => $reasonTitle,
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order_design',
        ]);

        $part = $supplyOrder->designSnapshot?->parts()
            ->where('component_id', $component->id)
            ->first();

        $part?->update([
            'supplier_approved_at' => $approved ? now() : null,
            'supplier_rejected_at' => $approved ? null : now(),
        ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'supply.officer',
                'supply.printed-officer',
                'supply.manager',
                'supply.printed-manager',
                'design-projects.manage',
                'design-projects.manage.own',
            ),
            NotificationCatalog::supplyOrderDesignReviewed($supplyOrder, $approved, $reasonTitle, $actor),
            $actor,
        );

        return $this->respond($supplyOrder);
    }

    /**
     * Step 2 of supplier approval: approve/reject the supply line itself.
     */
    public function approve(ApproveSupplyComponentRequest $request, SupplyOrder $supplyOrder, InvoiceItemComponent $component): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        $this->assertComponentBelongs($supplyOrder, $component);
        (new SupplyOrderWorkflow)->assertSupplierDesignApproved($supplyOrder, $component);

        $data = $request->validated();
        $approved = (bool) $data['approved'];
        $reasonTitle = $approved
            ? null
            : RejectionReason::find($data['rejection_reason_id'] ?? null)?->title;

        $component->update([
            'supplier_approved' => $approved,
            'rejection_reason_id' => $approved ? null : ($data['rejection_reason_id'] ?? null),
            'rejection_reason_title' => $reasonTitle,
            'rejection_notes' => $approved ? null : ($data['notes'] ?? null),
            'rejection_context' => $approved ? null : 'supply_order',
        ]);

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier approves a paid payment order (cash flow). This completes
     * the buying stage so the order can proceed.
     */
    public function approvePaymentOrder(SupplyOrder $supplyOrder, SupplyOrderPaymentOrder $paymentOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        abort_unless($paymentOrder->supply_order_id === $supplyOrder->id, 404);

        (new ApproveSupplyOrderPaymentAction)->execute($paymentOrder, auth('admin-api')->id());

        return $this->respond($supplyOrder);
    }

    /**
     * The supplier rejects a paid payment order. The order becomes dead and
     * finance must create a new payment order.
     */
    public function rejectPaymentOrder(
        RejectSupplyOrderPaymentOrderRequest $request,
        SupplyOrder $supplyOrder,
        SupplyOrderPaymentOrder $paymentOrder,
    ): JsonResponse {
        $this->assertCanAct($supplyOrder);
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrder);
        abort_unless($paymentOrder->supply_order_id === $supplyOrder->id, 404);

        $data = $request->validated();

        (new RejectSupplyOrderPaymentOrderAction)->execute(
            $paymentOrder,
            (int) $data['rejection_reason_id'],
            $data['rejection_notes'] ?? null,
            auth('admin-api')->id(),
        );

        return $this->respond($supplyOrder);
    }

    /**
     * Cancel a supply order flagged by the cancelled parent invoice. Only
     * allowed after the supplier confirms and before the warehouse receives items.
     */
    public function cancel(SupplyOrder $supplyOrder): JsonResponse
    {
        $this->assertCanAct($supplyOrder);
        (new CancelSupplyOrderAction)->execute($supplyOrder, true);

        return $this->respond($supplyOrder);
    }

    protected function assertCanAct(SupplyOrder $order): void
    {
        $this->authorize('act', $order);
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
    protected function paymentRequestRelations(): array
    {
        return [
            'supplyOrder.supplier',
            'supplyOrder.invoice',
            'supplyOrder.invoiceMedia',
            'supplyOrder.component.product.parent',
            'supplyOrder.component.invoiceItem',
            'supplyOrder.payments',
            'invoiceMedia',
            'paymentOrders.receiptMedia',
            'paymentOrders.chequeMedia',
            'paymentOrders.rejectedBy',
            'creator',
            'approver',
        ];
    }

    protected function relations(): array
    {
        return [
            'supplier', 'warehouse', 'stages', 'invoiceMedia', 'designSnapshot.parts',
            'invoice.latestCancellationRequest',
            'component.product.parent', 'component.product.category', 'component.product.parent.category',
            'component.product.unitOfMeasure', 'component.substitutedProduct', 'component.bomItem.product', 'component.invoiceItem.invoice',
            'latestRequest.invoiceMedia', 'latestRequest.paymentOrders.receiptMedia', 'latestRequest.paymentOrders.chequeMedia', 'latestRequest.paymentOrders.rejectedBy', 'requests.invoiceMedia', 'paymentOrders.receiptMedia', 'paymentOrders.chequeMedia', 'paymentOrders.rejectedBy', 'payments', 'rejections', 'delays', 'scraps.product', 'financeApprover', 'financeRequirementSetter',
        ];
    }
}
