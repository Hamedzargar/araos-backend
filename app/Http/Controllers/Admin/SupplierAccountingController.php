<?php

namespace App\Http\Controllers\Admin;

use App\Actions\SupplierAccounting\ApplySupplierCreditAction;
use App\Enums\SupplierCreditStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierAccounting\ApplySupplierCreditRequest;
use App\Http\Resources\SupplierAccountingOrderResource;
use App\Http\Resources\SupplierCreditResource;
use App\Http\Resources\SupplyOrderPaymentOrderResource;
use App\Http\Resources\SupplyOrderResource;
use App\Models\Supplier;
use App\Models\SupplierCredit;
use App\Models\SupplyOrder;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class SupplierAccountingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $suppliers = Supplier::query()
            ->when(isset($data['search']), fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$data['search']}%")
                ->orWhere('legal_name', 'like', "%{$data['search']}%")
                ->orWhere('national_id', 'like', "%{$data['search']}%")))
            ->orderBy('name')
            ->paginate((int) ($data['per_page'] ?? 15));

        $supplierIds = $suppliers->pluck('id');

        $orders = SupplyOrder::query()
            ->whereIn('supplier_id', $supplierIds)
            ->with(['latestRequest', 'paymentOrders', 'component', 'delayedChildren'])
            ->get()
            ->groupBy('supplier_id');

        $credits = SupplierCredit::query()
            ->whereIn('supplier_id', $supplierIds)
            ->where('status', SupplierCreditStatus::Open->value)
            ->get()
            ->groupBy('supplier_id');

        $rows = $suppliers->getCollection()->map(function (Supplier $supplier) use ($orders, $credits) {
            return array_merge(
                ['supplier' => $this->supplierSummary($supplier)],
                $this->supplierMetrics(
                    $orders->get($supplier->id, collect()),
                    $credits->get($supplier->id, collect()),
                ),
            );
        });

        return ApiResponse::success($rows, ApiResponse::paginationMeta($suppliers));
    }

    public function show(Request $request, Supplier $supplier): JsonResponse
    {
        $data = $request->validate([
            'settlement_method' => ['nullable', Rule::in(['cash', 'credit'])],
            'status' => ['nullable', Rule::in(['all', 'with_balance', 'overdue', 'settled'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $allOrders = SupplyOrder::query()
            ->where('supplier_id', $supplier->id)
            ->with(['latestRequest', 'paymentOrders', 'component.product', 'invoice', 'delayedChildren'])
            ->orderByDesc('id')
            ->get();

        $openCredits = $supplier->credits()
            ->where('status', SupplierCreditStatus::Open->value)
            ->get();

        $filtered = $allOrders
            ->when(isset($data['settlement_method']), fn ($orders) => $orders->where('settlement_method', $data['settlement_method']))
            ->filter(fn (SupplyOrder $order) => $this->matchesStatus($order, $data['status'] ?? 'all'))
            ->values();

        $page = max(1, $request->integer('page', 1));
        $perPage = (int) ($data['per_page'] ?? 15);
        $total = $filtered->count();
        $items = $filtered->forPage($page, $perPage)->values();

        return ApiResponse::success([
            'supplier' => $this->supplierSummary($supplier),
            'summary' => $this->supplierMetrics($allOrders, $openCredits),
            'orders' => SupplierAccountingOrderResource::collection($items),
        ], [
            'current_page' => $page,
            'last_page' => max(1, (int) ceil($total / $perPage)),
            'per_page' => $perPage,
            'total' => $total,
            'from' => $total > 0 ? (($page - 1) * $perPage) + 1 : null,
            'to' => $total > 0 ? min($page * $perPage, $total) : null,
        ]);
    }

    public function order(Supplier $supplier, SupplyOrder $order): JsonResponse
    {
        abort_unless($order->supplier_id === $supplier->id, 404);

        $order->load([
            'supplier', 'warehouse', 'component.product', 'invoice', 'latestRequest.paymentOrders',
            'paymentOrders', 'stages', 'payments', 'delayedChildren',
        ]);

        return ApiResponse::success([
            'supply_order' => new SupplyOrderResource($order),
        ]);
    }

    public function credits(Supplier $supplier): JsonResponse
    {
        $credits = $supplier->credits()->orderByDesc('id')->get();

        return ApiResponse::success([
            'supplier' => $this->supplierSummary($supplier),
            'credit_balance' => (float) $credits
                ->where('status', SupplierCreditStatus::Open)
                ->sum('remaining_amount'),
            'credits' => SupplierCreditResource::collection($credits),
        ]);
    }

    public function applyCredit(ApplySupplierCreditRequest $request, SupplierCredit $credit): JsonResponse
    {
        $order = SupplyOrder::findOrFail($request->integer('supply_order_id'));

        $paymentOrder = (new ApplySupplierCreditAction)->execute(
            $credit,
            $order,
            (float) $request->validated('amount'),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'payment_order' => new SupplyOrderPaymentOrderResource(
                $paymentOrder->load(['supplyOrder', 'request', 'supplierCredit']),
            ),
            'credit' => new SupplierCreditResource($credit->fresh()),
            'supply_order' => new SupplyOrderResource($order->fresh([
                'supplier', 'warehouse', 'component.product', 'invoice', 'latestRequest.paymentOrders',
                'paymentOrders', 'stages', 'payments',
            ])),
        ]);
    }

    /**
     * @param  Collection<int, SupplyOrder>  $orders
     * @param  Collection<int, SupplierCredit>  $credits
     * @return array<string, mixed>
     */
    protected function supplierMetrics(Collection $orders, Collection $credits): array
    {
        $totalPurchase = 0.0;
        $totalPaid = 0.0;
        $openPurchase = 0.0;
        $openOrders = 0;

        foreach ($orders as $order) {
            $invoiceAmount = $order->effectiveInvoiceAmount();
            $requested = $order->effectiveRequestedAmount();
            $paidMoney = $this->paidMoney($order);
            $settled = $this->settledAmount($order);
            $remaining = max(0, $requested - $settled);

            $totalPurchase += $invoiceAmount;
            $totalPaid += $paidMoney;

            if ($order->status !== SupplyOrderStatus::Cancelled && $remaining > 0) {
                $openPurchase += $remaining;
                $openOrders++;
            }
        }

        $creditBalance = (float) $credits->sum('remaining_amount');

        return [
            'total_purchase' => round($totalPurchase, 2),
            'total_paid' => round($totalPaid, 2),
            'total_debt' => round(max(0, $openPurchase - $creditBalance), 2),
            'open_purchase' => round($openPurchase, 2),
            'credit_balance' => round($creditBalance, 2),
            'open_orders_count' => $openOrders,
        ];
    }

    /**
     * @return array{id: int, name: string|null, legal_name: string|null, national_id: string|null}
     */
    protected function supplierSummary(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'name' => $supplier->name,
            'legal_name' => $supplier->legal_name,
            'national_id' => $supplier->national_id,
        ];
    }

    protected function invoiceAmount(SupplyOrder $order): float
    {
        return (float) ($order->documentAmount() ?? $order->requestedAmount() ?? $order->systemAmount() ?? 0);
    }

    protected function requestedAmount(SupplyOrder $order): float
    {
        return (float) ($order->requestedAmount() ?? $order->documentAmount() ?? $order->systemAmount() ?? 0);
    }

    protected function paidMoney(SupplyOrder $order): float
    {
        return (float) $order->paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Paid)
            ->whereNull('supplier_credit_id')
            ->sum('amount');
    }

    protected function settledAmount(SupplyOrder $order): float
    {
        return (float) $order->paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Paid)
            ->sum('amount');
    }

    protected function matchesStatus(SupplyOrder $order, string $status): bool
    {
        if ($status === 'all') {
            return true;
        }

        if ($order->status === SupplyOrderStatus::Cancelled) {
            return false;
        }

        $requested = $order->effectiveRequestedAmount();
        $settled = $this->settledAmount($order);
        $remaining = max(0, $requested - $settled);

        return match ($status) {
            'with_balance' => $remaining > 0,
            'overdue' => $this->isOverdue($order),
            'settled' => $remaining <= 0,
            default => true,
        };
    }

    protected function isOverdue(SupplyOrder $order): bool
    {
        $today = now()->toDateString();

        return $order->paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Pending)
            ->contains(fn ($paymentOrder) => $paymentOrder->due_date !== null
                && $paymentOrder->due_date->toDateString() < $today);
    }
}
