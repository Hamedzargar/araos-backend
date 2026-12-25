<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Supply\CreateSupplyOrderPaymentOrdersAction;
use App\Actions\Supply\PaySupplyOrderPaymentOrderAction;
use App\Actions\Supply\RejectSupplyOrderRequestAction;
use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\RejectSupplyOrderRequestRequest;
use App\Http\Requests\Supply\CreateSupplyOrderPaymentOrdersRequest;
use App\Http\Requests\Supply\PaySupplyOrderPaymentOrderRequest;
use App\Http\Resources\SupplyOrderPaymentOrderResource;
use App\Http\Resources\SupplyOrderRequestResource;
use App\Http\Resources\SupplyOrderResource;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Support\ApiResponse;
use App\Support\SupplyOrderWorkflow;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinanceSupplyOrderPaymentRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(SupplyOrderRequestStatus::class)],
            'finance_status' => ['nullable', Rule::enum(SupplyOrderFinanceStatus::class)],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'supply_order_id' => ['nullable', 'integer', 'exists:supply_orders,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = SupplyOrderRequest::query()
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['finance_status']), fn ($q) => $q->whereHas(
                'supplyOrder',
                fn ($order) => $order->where('finance_status', $data['finance_status'])
            ))
            ->when(isset($data['supplier_id']), fn ($q) => $q->whereHas(
                'supplyOrder',
                fn ($order) => $order->where('supplier_id', (int) $data['supplier_id'])
            ))
            ->when(isset($data['supply_order_id']), fn ($q) => $q->where('supply_order_id', (int) $data['supply_order_id']))
            ->when(isset($data['search']), fn ($q) => $q->whereHas(
                'supplyOrder.supplier',
                fn ($supplier) => $supplier->where('name', 'like', "%{$data['search']}%")
                    ->orWhere('legal_name', 'like', "%{$data['search']}%")
            ));

        $requests = (clone $base)
            ->with([
                'supplyOrder.supplier',
                'supplyOrder.component.product.parent',
                'invoiceMedia',
                'paymentOrders.receiptMedia',
                'paymentOrders.chequeMedia',
                'paymentOrders.rejectedBy',
                'creator',
                'approver',
            ])
            ->orderByDesc('created_at')
            ->paginate((int) ($data['per_page'] ?? 20));

        $requestIds = (clone $base)->pluck('id');
        $orderBase = SupplyOrderPaymentOrder::query()->whereIn('supply_order_request_id', $requestIds);
        $mismatchRequests = (clone $base)
            ->whereNotNull('system_amount')
            ->whereNotNull('document_amount')
            ->whereColumn('document_amount', '!=', 'system_amount');

        $metrics = [
            'pending' => (clone $base)->where('status', SupplyOrderRequestStatus::Pending->value)->count(),
            'pending_amount' => (float) (clone $base)->where('status', SupplyOrderRequestStatus::Pending->value)->sum('requested_amount'),
            'approved' => (clone $base)->where('status', SupplyOrderRequestStatus::Approved->value)->count(),
            'approved_amount' => (float) (clone $base)->where('status', SupplyOrderRequestStatus::Approved->value)->sum('requested_amount'),
            'rejected' => (clone $base)->where('status', SupplyOrderRequestStatus::Rejected->value)->count(),
            'rejected_amount' => (float) (clone $base)->where('status', SupplyOrderRequestStatus::Rejected->value)->sum('requested_amount'),
            'not_required' => (clone $base)->where('status', SupplyOrderRequestStatus::NotRequired->value)->count(),
            'not_required_amount' => (float) (clone $base)->where('status', SupplyOrderRequestStatus::NotRequired->value)->sum('system_amount'),
            'payment_orders_count' => (clone $orderBase)->count(),
            'payment_orders_amount' => (float) (clone $orderBase)->sum('amount'),
            'mismatch' => (clone $mismatchRequests)->count(),
            'mismatch_amount' => (float) (clone $mismatchRequests)
                ->selectRaw('COALESCE(SUM(document_amount - system_amount), 0) as total')
                ->value('total'),
            'total' => (clone $base)->count(),
            'total_system_amount' => (float) (clone $base)->sum('system_amount'),
            'total_requested_amount' => (float) (clone $base)->sum('requested_amount'),
        ];

        return ApiResponse::success(
            SupplyOrderRequestResource::collection($requests),
            array_merge(ApiResponse::paginationMeta($requests), ['metrics' => $metrics]),
        );
    }

    public function show(SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource($supplyOrderRequest->load($this->relations())),
        ]);
    }

    public function paymentOrders(CreateSupplyOrderPaymentOrdersRequest $request, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrderRequest->supplyOrder);

        $data = $request->validated();
        $mismatchType = $data['mismatch_type']
            ?? collect($data['orders'])->pluck('mismatch_type')->filter()->first();

        $orders = (new CreateSupplyOrderPaymentOrdersAction)->execute(
            $supplyOrderRequest,
            $data['orders'],
            auth('admin-api')->id(),
            $mismatchType,
        );

        $orders = collect($orders)->map(fn (SupplyOrderPaymentOrder $order) => $order->load($this->paymentOrderRelations()));

        return ApiResponse::success([
            'payment_orders' => SupplyOrderPaymentOrderResource::collection($orders),
            'payment_request' => new SupplyOrderRequestResource(
                $supplyOrderRequest->fresh($this->relations()),
            ),
        ]);
    }

    public function reject(RejectSupplyOrderRequestRequest $request, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        (new SupplyOrderWorkflow)->assertInvoiceActive($supplyOrderRequest->supplyOrder);

        $data = $request->validated();

        (new RejectSupplyOrderRequestAction)->execute(
            $supplyOrderRequest->supplyOrder,
            $supplyOrderRequest,
            (int) $data['rejection_reason_id'],
            $data['rejection_notes'] ?? null,
            auth('admin-api')->id(),
        );

        return $this->respond($supplyOrderRequest->fresh($this->relations()));
    }

    public function payOrder(PaySupplyOrderPaymentOrderRequest $request, SupplyOrderPaymentOrder $paymentOrder): JsonResponse
    {
        (new SupplyOrderWorkflow)->assertInvoiceActive($paymentOrder->supplyOrder);

        $order = (new PaySupplyOrderPaymentOrderAction)->execute(
            $paymentOrder,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'payment_order' => new SupplyOrderPaymentOrderResource($order->load($this->paymentOrderRelations())),
        ]);
    }

    public function paymentOrderIndex(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(SupplyOrderPaymentOrderStatus::class)],
            'supply_order_id' => ['nullable', 'integer', 'exists:supply_orders,id'],
            'supply_order_request_id' => ['nullable', 'integer', 'exists:supply_order_requests,id'],
            'supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'due_from' => ['nullable', 'string'],
            'due_to' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = SupplyOrderPaymentOrder::query()
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['supply_order_id']), fn ($q) => $q->where('supply_order_id', (int) $data['supply_order_id']))
            ->when(isset($data['supply_order_request_id']), fn ($q) => $q->where('supply_order_request_id', (int) $data['supply_order_request_id']))
            ->when(isset($data['supplier_id']), fn ($q) => $q->whereHas(
                'supplyOrder',
                fn ($order) => $order->where('supplier_id', (int) $data['supplier_id'])
            ))
            ->when(isset($data['due_from']), fn ($q) => $q->whereDate('due_date', '>=', $data['due_from']))
            ->when(isset($data['due_to']), fn ($q) => $q->whereDate('due_date', '<=', $data['due_to']))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('reference', 'like', "%{$data['search']}%")
                    ->orWhereHas('supplyOrder.supplier', fn ($supplier) => $supplier
                        ->where('name', 'like', "%{$data['search']}%")
                        ->orWhere('legal_name', 'like', "%{$data['search']}%"))
            ));

        $orders = (clone $base)
            ->with($this->paymentOrderRelations())
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 20));

        $metrics = [
            'pending' => (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Pending->value)->count(),
            'pending_amount' => (float) (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Pending->value)->sum('amount'),
            'paid' => (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Paid->value)->count(),
            'paid_amount' => (float) (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Paid->value)->sum('amount'),
            'rejected' => (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Rejected->value)->count(),
            'rejected_amount' => (float) (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Rejected->value)->sum('amount'),
            'cancelled' => (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Cancelled->value)->count(),
            'cancelled_amount' => (float) (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Cancelled->value)->sum('amount'),
            'total' => (clone $base)->count(),
            'total_amount' => (float) (clone $base)->sum('amount'),
        ];

        return ApiResponse::success(
            SupplyOrderPaymentOrderResource::collection($orders),
            array_merge(ApiResponse::paginationMeta($orders), ['metrics' => $metrics]),
        );
    }

    public function paymentOrderShow(SupplyOrderPaymentOrder $paymentOrder): JsonResponse
    {
        return ApiResponse::success([
            'payment_order' => new SupplyOrderPaymentOrderResource($paymentOrder->load($this->paymentOrderRelations())),
        ]);
    }

    public function mismatchTypes(): JsonResponse
    {
        $types = collect(config('supply_order.mismatch_types', []))
            ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
            ->values();

        return ApiResponse::success(['mismatch_types' => $types]);
    }

    protected function respond(SupplyOrderRequest $request): JsonResponse
    {
        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource($request->load($this->relations())),
            'supply_order' => new SupplyOrderResource($request->supplyOrder->load([
                'supplier', 'warehouse', 'stages', 'paymentOrders.receiptMedia', 'paymentOrders.chequeMedia', 'paymentOrders.rejectedBy', 'latestRequest.paymentOrders.receiptMedia', 'latestRequest.paymentOrders.chequeMedia', 'latestRequest.paymentOrders.rejectedBy',
            ])),
        ]);
    }

    protected function paymentOrderRelations(): array
    {
        return [
            'supplyOrder.supplier',
            'supplyOrder.invoice.latestCancellationRequest',
            'supplyOrder.component.product',
            'request',
            'receiptMedia',
            'chequeMedia',
            'rejectedBy',
        ];
    }

    protected function relations(): array
    {
        return [
            'supplyOrder.supplier',
            'supplyOrder.invoice.latestCancellationRequest',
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
}
