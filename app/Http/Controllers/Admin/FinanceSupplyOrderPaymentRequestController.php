<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Supply\ApproveSupplyOrderPaymentRequestAction;
use App\Actions\Supply\CreateSupplyOrderPaymentOrdersAction;
use App\Actions\Supply\PaySupplyOrderPaymentOrderAction;
use App\Actions\Supply\RejectSupplyOrderPaymentRequestAction;
use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supply\CreateSupplyOrderPaymentOrdersRequest;
use App\Http\Requests\Supply\PaySupplyOrderPaymentOrderRequest;
use App\Http\Requests\Supply\RejectSupplyOrderPaymentRequestRequest;
use App\Http\Resources\SupplyOrderPaymentOrderResource;
use App\Http\Resources\SupplyOrderRequestResource;
use App\Http\Resources\SupplyOrderResource;
use App\Models\RejectionReason;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FinanceSupplyOrderPaymentRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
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
                'paymentOrders',
                'creator',
                'approver',
            ])
            ->orderByDesc('created_at')
            ->paginate((int) ($data['per_page'] ?? 20));

        $requestIds = (clone $base)->pluck('id');
        $orderBase = SupplyOrderPaymentOrder::query()->whereIn('supply_order_request_id', $requestIds);
        $mismatchOrders = (clone $orderBase)->where(
            fn ($q) => $q->where('mismatch_acknowledged', true)->orWhereNotNull('mismatch_type')
        );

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
            'mismatch' => (clone $mismatchOrders)->count(),
            'mismatch_amount' => (float) (clone $mismatchOrders)->sum('amount'),
            'total' => (clone $base)->count(),
            'total_system_amount' => (float) (clone $base)->sum('system_amount'),
            'total_requested_amount' => (float) (clone $base)->sum('requested_amount'),
        ];

        return SupplyOrderRequestResource::collection($requests)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($requests), ['metrics' => $metrics]),
        ]);
    }

    public function show(SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource($supplyOrderRequest->load($this->relations())),
        ]);
    }

    public function approve(SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $request = (new ApproveSupplyOrderPaymentRequestAction)->execute(
            $supplyOrderRequest,
            auth('admin-api')->id(),
        );

        return $this->respond($request);
    }

    public function reject(RejectSupplyOrderPaymentRequestRequest $request, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $paymentRequest = (new RejectSupplyOrderPaymentRequestAction)->execute(
            $supplyOrderRequest,
            (int) $request->validated()['rejection_reason_id'],
            $request->validated()['rejection_notes'] ?? null,
        );

        return $this->respond($paymentRequest);
    }

    public function paymentOrders(CreateSupplyOrderPaymentOrdersRequest $request, SupplyOrderRequest $supplyOrderRequest): JsonResponse
    {
        $orders = (new CreateSupplyOrderPaymentOrdersAction)->execute(
            $supplyOrderRequest,
            $request->validated()['orders'],
            auth('admin-api')->id(),
        );

        $orders = collect($orders)->map(fn (SupplyOrderPaymentOrder $order) => $order->load($this->paymentOrderRelations()));

        return ApiResponse::success([
            'payment_orders' => SupplyOrderPaymentOrderResource::collection($orders),
            'payment_request' => new SupplyOrderRequestResource(
                $supplyOrderRequest->fresh($this->relations()),
            ),
        ]);
    }

    public function payOrder(PaySupplyOrderPaymentOrderRequest $request, SupplyOrderPaymentOrder $paymentOrder): JsonResponse
    {
        $order = (new PaySupplyOrderPaymentOrderAction)->execute(
            $paymentOrder,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'payment_order' => new SupplyOrderPaymentOrderResource($order->load($this->paymentOrderRelations())),
        ]);
    }

    public function paymentOrderIndex(Request $request): AnonymousResourceCollection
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
            'cancelled' => (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Cancelled->value)->count(),
            'cancelled_amount' => (float) (clone $base)->where('status', SupplyOrderPaymentOrderStatus::Cancelled->value)->sum('amount'),
            'total' => (clone $base)->count(),
            'total_amount' => (float) (clone $base)->sum('amount'),
        ];

        return SupplyOrderPaymentOrderResource::collection($orders)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($orders), ['metrics' => $metrics]),
        ]);
    }

    public function paymentOrderShow(SupplyOrderPaymentOrder $paymentOrder): JsonResponse
    {
        return ApiResponse::success([
            'payment_order' => new SupplyOrderPaymentOrderResource($paymentOrder->load($this->paymentOrderRelations())),
        ]);
    }

    public function rejectionReasons(): JsonResponse
    {
        $reasons = RejectionReason::query()
            ->where('context', 'supply_order')
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'title']);

        return ApiResponse::success([
            'rejection_reasons' => $reasons->map(fn (RejectionReason $reason) => [
                'id' => $reason->id,
                'title' => $reason->title,
            ])->values(),
        ]);
    }

    protected function respond(SupplyOrderRequest $request): JsonResponse
    {
        return ApiResponse::success([
            'payment_request' => new SupplyOrderRequestResource($request->load($this->relations())),
            'supply_order' => new SupplyOrderResource($request->supplyOrder->load([
                'supplier', 'warehouse', 'stages', 'paymentOrders', 'latestRequest.paymentOrders',
            ])),
        ]);
    }

    protected function paymentOrderRelations(): array
    {
        return [
            'supplyOrder.supplier',
            'supplyOrder.component.product',
            'request',
            'receiptMedia',
            'chequeMedia',
        ];
    }

    protected function relations(): array
    {
        return [
            'supplyOrder.supplier',
            'supplyOrder.invoice',
            'supplyOrder.invoiceMedia',
            'supplyOrder.component.product.parent',
            'supplyOrder.component.invoiceItem',
            'supplyOrder.payments',
            'invoiceMedia',
            'paymentOrders',
            'creator',
            'approver',
        ];
    }
}
