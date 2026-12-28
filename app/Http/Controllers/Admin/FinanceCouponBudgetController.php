<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Coupon\CloseCouponBudgetAction;
use App\Actions\Coupon\CreateCouponBudgetAction;
use App\Enums\CouponBudgetStatus;
use App\Enums\CouponSeason;
use App\Enums\CouponStatus;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coupon\StoreCouponBudgetRequest;
use App\Http\Resources\CouponBudgetResource;
use App\Http\Resources\CouponLedgerResource;
use App\Models\Coupon;
use App\Models\CouponBudget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FinanceCouponBudgetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'quarter' => ['nullable', Rule::enum(CouponSeason::class)],
            'status' => ['nullable', Rule::enum(CouponBudgetStatus::class)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $budgets = CouponBudget::query()
            ->with('creator')
            ->withSum('unusedCoupons as reserved_amount', 'amount')
            ->withSum('usedCoupons as consumed_amount', 'amount')
            ->withSum('returnedCoupons as returned_amount', 'amount')
            ->when(isset($data['year']), fn ($q) => $q->where('year', (int) $data['year']))
            ->when(isset($data['quarter']), fn ($q) => $q->where('quarter', (int) $data['quarter']))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->orderByDesc('year')
            ->orderByDesc('quarter')
            ->paginate((int) ($data['per_page'] ?? 20));

        return CouponBudgetResource::collection($budgets);
    }

    public function store(StoreCouponBudgetRequest $request): JsonResponse
    {
        $budget = (new CreateCouponBudgetAction)->execute(
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'budget' => new CouponBudgetResource($budget),
        ]);
    }

    public function close(CouponBudget $couponBudget): JsonResponse
    {
        $budget = (new CloseCouponBudgetAction)->execute($couponBudget);

        return ApiResponse::success([
            'budget' => new CouponBudgetResource($budget),
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        $data = $this->budgetFilters($request);

        $budgetQuery = $this->budgetQuery($data);
        $couponQuery = $this->couponQuery($data);

        $allocated = (float) (clone $budgetQuery)->sum('amount');
        $reserved = (float) (clone $couponQuery)->where('status', CouponStatus::Unused->value)->sum('amount');
        $consumed = (float) (clone $couponQuery)->where('status', CouponStatus::Used->value)->sum('amount');
        $returned = (float) (clone $couponQuery)->whereIn('status', [
            CouponStatus::Returned->value,
            CouponStatus::Cancelled->value,
        ])->sum('amount');

        $totalSales = (float) Invoice::query()
            ->whereIn('status', [
                InvoiceStatus::FinanceApproved->value,
                InvoiceStatus::Supply->value,
                InvoiceStatus::Production->value,
                InvoiceStatus::ReadyForDelivery->value,
                InvoiceStatus::Completed->value,
            ])
            ->sum('total');

        return ApiResponse::success([
            'summary' => [
                'total_sales' => $totalSales,
                'allocated_budget' => $allocated,
                'available_budget' => max(0, $allocated - $reserved - $consumed),
                'reserved_amount' => $reserved,
                'consumed_amount' => $consumed,
                'returned_amount' => $returned,
            ],
        ]);
    }

    public function ledger(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'quarter' => ['nullable', Rule::enum(CouponSeason::class)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'status' => ['nullable', Rule::enum(CouponStatus::class)],
            'date_from' => ['nullable', new JalaliDateRule],
            'date_to' => ['nullable', new JalaliDateRule],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $coupons = $this->ledgerQuery($data)
            ->with(['budget', 'invoice.items.bundle', 'customer'])
            ->orderByDesc('created_at')
            ->paginate((int) ($data['per_page'] ?? 20));

        return CouponLedgerResource::collection($coupons);
    }

    public function yearly(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'status' => ['nullable', Rule::in(['active', 'closed'])],
        ]);

        $years = CouponBudget::query()
            ->when(isset($data['year']), fn ($q) => $q->where('year', (int) $data['year']))
            ->distinct()
            ->orderByDesc('year')
            ->pluck('year');

        $rows = $years->map(function ($year) {
            $budgets = CouponBudget::query()
                ->where('year', $year)
                ->withSum('coupons as total_discount_amount', 'amount')
                ->withSum('unusedCoupons as reserved_amount', 'amount')
                ->withSum('usedCoupons as consumed_amount', 'amount')
                ->withSum('returnedCoupons as returned_amount', 'amount')
                ->get();

            $allocated = (float) $budgets->sum('amount');
            $totalDiscount = (float) $budgets->sum('total_discount_amount');
            $reserved = (float) $budgets->sum('reserved_amount');
            $consumed = (float) $budgets->sum('consumed_amount');
            $returned = (float) $budgets->sum('returned_amount');

            $invoiceIds = Coupon::query()
                ->whereHas('budget', fn ($q) => $q->where('year', $year))
                ->where('status', CouponStatus::Used->value)
                ->whereNotNull('invoice_id')
                ->distinct()
                ->pluck('invoice_id');

            $totalOrderAmount = (float) Invoice::query()
                ->whereIn('id', $invoiceIds)
                ->sum('total');

            return [
                'year' => $year,
                'total_order_amount' => $totalOrderAmount,
                'total_discount_amount' => $totalDiscount,
                'allocated_budget' => $allocated,
                'reserved_amount' => $reserved,
                'consumed_amount' => $consumed,
                'returned_amount' => $returned,
                'discount_percent' => $totalOrderAmount > 0
                    ? round($totalDiscount / $totalOrderAmount * 100, 2)
                    : 0,
                'consumption_percent' => $allocated > 0
                    ? round($consumed / $allocated * 100, 2)
                    : 0,
                'status' => $budgets->contains(fn (CouponBudget $budget) => $budget->status === CouponBudgetStatus::Active)
                    ? 'active'
                    : 'closed',
                'status_label' => $budgets->contains(fn (CouponBudget $budget) => $budget->status === CouponBudgetStatus::Active)
                    ? 'فعال'
                    : 'بسته شده',
            ];
        });

        if (isset($data['status'])) {
            $rows = $rows->where('status', $data['status'])->values();
        }

        return ApiResponse::success(['years' => $rows->values()]);
    }

    public function quarterly(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
        ]);

        $year = (int) ($data['year'] ?? CouponSeason::currentYear());

        $budgets = CouponBudget::query()
            ->where('year', $year)
            ->withSum('unusedCoupons as reserved_amount', 'amount')
            ->withSum('usedCoupons as consumed_amount', 'amount')
            ->withSum('returnedCoupons as returned_amount', 'amount')
            ->get()
            ->keyBy(fn (CouponBudget $budget) => $budget->quarter?->value);

        $rows = collect(CouponSeason::cases())->map(function (CouponSeason $season) use ($budgets) {
            $budget = $budgets->get($season->value);
            $allocated = (float) ($budget?->amount ?? 0);
            $reserved = (float) ($budget?->reserved_amount ?? 0);
            $consumed = (float) ($budget?->consumed_amount ?? 0);
            $returned = (float) ($budget?->returned_amount ?? 0);

            return [
                'quarter' => $season->value,
                'quarter_label' => $season->label(),
                'budget_id' => $budget?->id,
                'allocated_amount' => $budget ? $allocated : null,
                'reserved_amount' => $reserved,
                'consumed_amount' => $consumed,
                'returned_amount' => $returned,
                'consumption_percent' => $allocated > 0
                    ? round($consumed / $allocated * 100, 2)
                    : 0,
                'status' => $budget?->status?->value,
                'status_label' => $budget?->status?->label() ?? 'تخصیص داده نشده',
            ];
        });

        return ApiResponse::success(['year' => $year, 'quarters' => $rows]);
    }

    public function customers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'quarter' => ['nullable', Rule::enum(CouponSeason::class)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = $this->couponQuery($data)
            ->where('status', CouponStatus::Used->value)
            ->whereNotNull('customer_id')
            ->when(isset($data['customer_id']), fn ($q) => $q->where('customer_id', (int) $data['customer_id']))
            ->when(isset($data['search']), fn ($q) => $q->whereHas(
                'customer',
                fn ($customer) => $customer->where('legal_name', 'like', "%{$data['search']}%")
            ));

        $paginator = (clone $base)
            ->selectRaw('customer_id, COUNT(DISTINCT invoice_id) as order_count, SUM(amount) as discount_received')
            ->groupBy('customer_id')
            ->orderByDesc('discount_received')
            ->paginate((int) ($data['per_page'] ?? 20));

        $customerIds = collect($paginator->items())->pluck('customer_id')->all();
        $customers = Customer::query()->whereIn('id', $customerIds)->get()->keyBy('id');

        $invoiceIds = (clone $base)
            ->whereIn('customer_id', $customerIds)
            ->whereNotNull('invoice_id')
            ->pluck('invoice_id')
            ->unique();

        $invoiceTotals = Invoice::query()
            ->whereIn('id', $invoiceIds)
            ->selectRaw('customer_id, SUM(total) as total_order_amount')
            ->groupBy('customer_id')
            ->pluck('total_order_amount', 'customer_id');

        $seasons = (clone $base)
            ->whereIn('customer_id', $customerIds)
            ->with('budget')
            ->get()
            ->groupBy('customer_id')
            ->map(fn ($coupons) => $coupons
                ->map(fn ($coupon) => $coupon->budget?->quarter)
                ->filter()
                ->unique()
                ->map(fn (CouponSeason $season) => $season->label())
                ->values());

        $items = collect($paginator->items())->map(fn ($row) => [
            'customer_id' => $row->customer_id,
            'customer' => $customers->get($row->customer_id)?->legal_name,
            'order_count' => (int) $row->order_count,
            'total_order_amount' => (float) ($invoiceTotals[$row->customer_id] ?? 0),
            'discount_received' => (float) $row->discount_received,
            'seasons' => $seasons->get($row->customer_id, []),
        ]);

        return ApiResponse::success(
            $items,
            ApiResponse::paginationMeta($paginator),
        );
    }

    protected function budgetFilters(Request $request): array
    {
        return $request->validate([
            'year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'quarter' => ['nullable', Rule::enum(CouponSeason::class)],
        ]);
    }

    protected function budgetQuery(array $data)
    {
        return CouponBudget::query()
            ->when(isset($data['year']), fn ($q) => $q->where('year', (int) $data['year']))
            ->when(isset($data['quarter']), fn ($q) => $q->where('quarter', (int) $data['quarter']));
    }

    protected function couponQuery(array $data)
    {
        return Coupon::query()
            ->when(isset($data['year']) || isset($data['quarter']), fn ($q) => $q->whereHas(
                'budget',
                fn ($budget) => $budget
                    ->when(isset($data['year']), fn ($b) => $b->where('year', (int) $data['year']))
                    ->when(isset($data['quarter']), fn ($b) => $b->where('quarter', (int) $data['quarter']))
            ));
    }

    protected function ledgerQuery(array $data)
    {
        return $this->couponQuery($data)
            ->when(isset($data['customer_id']), fn ($q) => $q->where('customer_id', (int) $data['customer_id']))
            ->when(isset($data['invoice_id']), fn ($q) => $q->where('invoice_id', (int) $data['invoice_id']))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['date_from']), fn ($q) => $q->where(
                'created_at',
                '>=',
                JalaliDate::parseDateInput($data['date_from'])?->startOfDay()
            ))
            ->when(isset($data['date_to']), fn ($q) => $q->where(
                'created_at',
                '<=',
                JalaliDate::parseDateInput($data['date_to'])?->endOfDay()
            ))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('code', 'like', "%{$data['search']}%")
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->where('pre_invoice_code', 'like', "%{$data['search']}%")->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$data['search']}%"]))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('legal_name', 'like', "%{$data['search']}%"))
            ));
    }
}
