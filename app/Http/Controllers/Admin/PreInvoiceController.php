<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Coupon\ResolveCouponCodesAction;
use App\Actions\PreInvoice\AddInvoicePaymentAction;
use App\Actions\PreInvoice\AutoCancelPreInvoiceAction;
use App\Actions\PreInvoice\CreatePreInvoiceAction;
use App\Actions\PreInvoice\RequestInvoiceCancellationAction;
use App\Actions\PreInvoice\TransitionInvoiceStatusAction;
use App\Actions\PreInvoice\UploadInvoiceSlaAction;
use App\Enums\CreditStatus;
use App\Enums\DeliveryTiming;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OrderTrendRequest;
use App\Http\Requests\PreInvoice\CancelPreInvoiceRequest;
use App\Http\Requests\PreInvoice\PreInvoicePreviewRequest;
use App\Http\Requests\PreInvoice\PreInvoiceResolveRequest;
use App\Http\Requests\PreInvoice\StoreInvoicePaymentRequest;
use App\Http\Requests\PreInvoice\StorePreInvoiceRequest;
use App\Http\Requests\PreInvoice\TransitionInvoiceStatusRequest;
use App\Http\Requests\PreInvoice\UploadInvoiceSlaRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\CustomerUserResource;
use App\Http\Resources\InvoiceCancellationRequestResource;
use App\Http\Resources\PreInvoiceCardResource;
use App\Http\Resources\PreInvoiceResource;
use App\Models\Bundle;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Product;
use App\Models\WarehouseStock;
use App\Support\ApiResponse;
use App\Support\BankAccount;
use App\Support\BundleMaterialExplosion;
use App\Support\BundleSelectionResolver;
use App\Support\InvoicePdf;
use App\Support\JalaliDate;
use App\Support\LeadAccess;
use App\Support\LeadTimeCalculator;
use App\Support\PreInvoicePdf;
use App\Support\PreInvoicePricingCalculator;
use App\Support\PreInvoiceTotalsCalculator;
use App\Support\ProductionCapacitySimulator;
use App\Support\SaleAccess;
use App\Support\SaleMethods;
use App\Support\SupplierCapacityChecker;
use App\Support\TrendSeries;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PreInvoiceController extends Controller
{
    /** Control-center stage filters (derived, not stored). */
    protected const STAGES = [
        'all',
        'customer_approved',
        'receipt_registered',
        'payment_rejected',
        'finance_approved',
        'ready_for_operations',
        'supply',
        'design',
        'production',
        'ready_for_delivery',
        'completed',
        'cancelled',
        'expired',
    ];

    /**
     * Control-center list: one card per order (pre-invoice/invoice), with stage
     * filters and per-stage counts. `type` separates the two pages:
     * `pre_invoice` (sales phase) / `invoice` (operations phase) / omitted = all.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $type = $request->input('type');

        if ($type === null) {
            $canInvoice = SaleAccess::canViewInvoicesAll($user) || SaleAccess::canManageInvoicesOwn($user);
            $canPre = SaleAccess::canViewPreInvoicesAll($user) || SaleAccess::canManagePreInvoicesOwn($user);

            if (! $canInvoice && ! $canPre) {
                abort(403);
            }

            if ($canInvoice && ! $canPre) {
                $type = 'invoice';
            } elseif ($canPre && ! $canInvoice) {
                $type = 'pre_invoice';
            }
        }

        if ($type === 'invoice'
            && ! SaleAccess::canViewInvoicesAll($user)
            && ! SaleAccess::canManageInvoicesOwn($user)) {
            abort(403);
        }

        if ($type === 'pre_invoice'
            && ! SaleAccess::canViewPreInvoicesAll($user)
            && ! SaleAccess::canManagePreInvoicesOwn($user)) {
            abort(403);
        }

        $base = match ($type) {
            'pre_invoice' => $this->preInvoiceBaseQuery(),
            'invoice' => $this->invoiceBaseQuery(),
            default => Invoice::query(),
        };

        $base = SaleAccess::scopeInvoiceList($base, $user, $type);

        $base = $base->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
            $q->where('pre_invoice_code', 'like', "%{$request->search}%")
                ->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$request->search}%"])
                ->orWhereHas('customer', fn ($c) => $c->where('legal_name', 'like', "%{$request->search}%"));
        }));

        $settlementStatus = $request->input('settlement_status', 'all');
        $settlementStatus = in_array($settlementStatus, ['all', 'pending', 'settled'], true)
            ? $settlementStatus
            : 'all';

        $base = $this->applySettlementStatus($base, $settlementStatus);

        $invoices = $this->applyStage(clone $base, $request->input('stage', 'all'))
            ->with(['customer', 'items.bundle.media', 'payments', 'latestCredit', 'latestCancellationRequest'])
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        $stages = collect($this->stagesFor($type))
            ->mapWithKeys(fn (string $stage) => [$stage => $this->applyStage(clone $base, $stage)->count()])
            ->all();

        return ApiResponse::success(
            PreInvoiceCardResource::collection($invoices),
            array_merge(
                ApiResponse::paginationMeta($invoices),
                ['type' => $type, 'stages' => $stages],
            ),
        );
    }

    public function trend(OrderTrendRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $type = $data['type'];

        if ($type === 'invoice'
            && ! SaleAccess::canViewInvoicesAll($user)
            && ! SaleAccess::canManageInvoicesOwn($user)) {
            abort(403);
        }

        if ($type === 'pre_invoice'
            && ! SaleAccess::canViewPreInvoicesAll($user)
            && ! SaleAccess::canManagePreInvoicesOwn($user)) {
            abort(403);
        }

        $base = match ($type) {
            'pre_invoice' => $this->preInvoiceBaseQuery(),
            'invoice' => $this->invoiceBaseQuery(),
        };

        $base = SaleAccess::scopeInvoiceList($base, $user, $type);
        [$from, $to, $bucket] = TrendSeries::range($data);

        return ApiResponse::success(array_merge(
            ['type' => $type],
            TrendSeries::build($base, 'created_at', $from, $to, $bucket),
        ));
    }

    protected function authorizeView(Invoice $invoice): void
    {
        abort_unless(SaleAccess::canViewInvoiceRecord(auth('admin-api')->user(), $invoice), 403);
    }

    protected function authorizeManage(Invoice $invoice): void
    {
        abort_unless(SaleAccess::canManageInvoiceRecord(auth('admin-api')->user(), $invoice), 403);
    }

    /**
     * sady: اقدامات فروش روی پیش‌فاکتور لید منقضی‌شده یا موجود در استخر سرد/خاموش ممنوع است.
     */
    protected function ensureLeadActionable(Invoice $invoice): void
    {
        $lead = $invoice->lead;

        if ($lead) {
            LeadAccess::ensureSalesActionAllowed($lead);
        }
    }

    /**
     * Statuses that count as a real invoice (past the pre-invoice phase).
     *
     * @return array<int, string>
     */
    protected function invoiceStatuses(): array
    {
        return [
            InvoiceStatus::FinanceApproved->value,
            InvoiceStatus::Supply->value,
            InvoiceStatus::Production->value,
            InvoiceStatus::ReadyForDelivery->value,
            InvoiceStatus::Completed->value,
        ];
    }

    /**
     * Pre-invoice page: current pre-invoices plus orders cancelled before they
     * reached finance approval (no production/design/supply records).
     */
    protected function preInvoiceBaseQuery(): Builder
    {
        return Invoice::query()->where(function ($q) {
            $q->where('status', InvoiceStatus::PreInvoice->value)
                ->orWhere(function ($q) {
                    $q->where('status', InvoiceStatus::Cancelled->value)
                        ->whereDoesntHave('productionBatches')
                        ->whereDoesntHave('designProjects')
                        ->whereDoesntHave('supplyOrders');
                });
        });
    }

    /**
     * Invoice page: real invoices plus orders cancelled after finance approval
     * (they already have production/design/supply records).
     */
    protected function invoiceBaseQuery(): Builder
    {
        return Invoice::query()->where(function ($q) {
            $q->whereIn('status', $this->invoiceStatuses())
                ->orWhere(function ($q) {
                    $q->where('status', InvoiceStatus::Cancelled->value)
                        ->where(function ($q) {
                            $q->whereHas('productionBatches')
                                ->orWhereHas('designProjects')
                                ->orWhereHas('supplyOrders');
                        });
                });
        });
    }

    /**
     * The stage pills available for a given `type`.
     *
     * @return array<int, string>
     */
    protected function stagesFor(?string $type): array
    {
        return match ($type) {
            'pre_invoice' => ['all', 'customer_approved', 'receipt_registered', 'payment_rejected', 'expired', 'cancelled'],
            'invoice' => ['all', 'finance_approved', 'supply', 'design', 'production', 'ready_for_delivery', 'completed', 'cancelled'],
            default => self::STAGES,
        };
    }

    /**
     * Apply the settlement filter. `remaining_amount` is derived, not stored:
     *   remaining = max(0, total - paid coupons)
     *             - (paid non-coupon/non-credit payments + approved credits)
     * `settled` = remaining <= 0, `pending` = remaining > 0.
     * Cancelled orders are excluded from both: a cancelled order is neither
     * awaiting settlement nor settled.
     */
    protected function applySettlementStatus(Builder $query, string $status): Builder
    {
        if ($status === 'all') {
            return $query;
        }

        $paidPayments = '(SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE invoice_id = invoices.id AND deleted_at IS NULL AND status = ? AND credit_id IS NULL AND method != ?)';
        $approvedCredits = '(SELECT COALESCE(SUM(approved_amount), 0) FROM credits WHERE invoice_id = invoices.id AND status IN (?, ?))';
        $couponDiscount = '(SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE invoice_id = invoices.id AND deleted_at IS NULL AND status = ? AND method = ?)';

        $paid = "($paidPayments + $approvedCredits)";
        $base = "GREATEST(0, invoices.total - $couponDiscount)";

        $bindings = [
            PaymentStatus::Paid->value,
            PaymentMethod::Coupon->value,
            CreditStatus::Consumed->value,
            CreditStatus::Paid->value,
            PaymentStatus::Paid->value,
            PaymentMethod::Coupon->value,
        ];

        $query->where('status', '!=', InvoiceStatus::Cancelled->value);

        return $status === 'settled'
            ? $query->whereRaw("$paid >= $base", $bindings)
            : $query->whereRaw("$paid < $base", $bindings);
    }

    /**
     * Apply a control-center stage filter. Stages are derived from the existing
     * status/flag/payments/valid_until — nothing extra is stored.
     */
    protected function applyStage(Builder $query, string $stage): Builder
    {
        if ($stage === 'cancelled') {
            return $query->where('status', InvoiceStatus::Cancelled->value);
        }

        if ($stage === 'all') {
            return $query;
        }

        // Every other stage excludes cancelled orders.
        $query = $query->where('status', '!=', InvoiceStatus::Cancelled->value);

        return match ($stage) {
            'customer_approved' => $query->where('customer_approved', true),
            'receipt_registered' => $query
                ->where(function ($query) {
                    $query->whereDoesntHave('payments', fn ($payment) => $payment->where('status', PaymentStatus::Rejected->value))
                        ->orWhereHas('payments', fn ($payment) => $payment->whereIn('status', [
                            PaymentStatus::Paid->value,
                            PaymentStatus::Pending->value,
                        ]));
                })
                ->whereRaw(
                    '(SELECT COALESCE(SUM(amount), 0) FROM invoice_payments WHERE invoice_id = invoices.id AND deleted_at IS NULL AND status != ?) < invoices.total * ?',
                    [PaymentStatus::Rejected->value, (float) config('pricing.invoice_conversion_threshold', 0.70)],
                ),
            'payment_rejected' => $query
                ->where('status', InvoiceStatus::PreInvoice->value)
                ->whereHas('payments', fn ($payment) => $payment->where('status', PaymentStatus::Rejected->value))
                ->whereDoesntHave('payments', fn ($payment) => $payment->whereIn('status', [
                    PaymentStatus::Paid->value,
                    PaymentStatus::Pending->value,
                ])),
            'finance_approved' => $query->where('status', InvoiceStatus::FinanceApproved->value),
            'ready_for_operations' => $query->where('status', InvoiceStatus::Supply->value),
            'supply' => $query->where('status', InvoiceStatus::Supply->value),
            'design' => $query->where('status', InvoiceStatus::Supply->value)->where('design_done', false),
            'production' => $query->where('status', InvoiceStatus::Production->value),
            'ready_for_delivery' => $query->where('status', InvoiceStatus::ReadyForDelivery->value),
            'completed' => $query->where('status', InvoiceStatus::Completed->value),
            'expired' => $query->where('valid_until', '<', now())
                ->whereNotIn('status', [InvoiceStatus::Completed->value, InvoiceStatus::Cancelled->value]),
            default => $query,
        };
    }

    /**
     * Company bank accounts for the payment "destination bank" select.
     */
    public function bankAccounts(): JsonResponse
    {
        abort_unless(SaleAccess::canCreatePreInvoice(auth('admin-api')->user()), 403);

        return ApiResponse::success(['bank_accounts' => BankAccount::all()]);
    }

    /**
     * Sale methods (key, label, rate) for the checkout select.
     */
    public function saleMethods(): JsonResponse
    {
        abort_unless(SaleAccess::canPreviewPreInvoice(auth('admin-api')->user()), 403);

        return ApiResponse::success(['sale_methods' => SaleMethods::all()]);
    }

    /**
     * Bridge: resolve a lead (and its customer/person + requested bundles) from
     * the pre-invoice code entered at checkout. The customer/person are shown
     * readonly; the bundles are offered for optional add.
     */
    public function resolveLead(PreInvoiceResolveRequest $request): JsonResponse
    {
        abort_unless(SaleAccess::canCreatePreInvoice(auth('admin-api')->user()), 403);

        $lead = Lead::where('lead_code', $request->validated()['pre_invoice_code'])
            ->with(['customer.wallet', 'customerUser.user', 'items.bundle'])
            ->first();

        if (! $lead) {
            return ApiResponse::error('lead_not_found', 'کد پیش‌فاکتور معتبر نیست.', [], 404);
        }

        return ApiResponse::success([
            'lead' => [
                'id' => $lead->id,
                'pre_invoice_code' => $lead->lead_code,
                'stage' => $lead->stage?->value,
                'stage_label' => $lead->stage?->label(),
            ],
            'customer' => $lead->customer ? new CustomerResource($lead->customer) : null,
            'customer_user' => $lead->customerUser ? new CustomerUserResource($lead->customerUser) : null,
            'wallet' => [
                'balance' => (float) ($lead->customer?->wallet?->balance ?? 0),
            ],
            'bundles' => $lead->items->where('type', 'bundle')->map(fn ($item) => [
                'bundle_id' => $item->bundle_id,
                'name' => $item->bundle?->name,
                'quantity' => (float) $item->quantity,
                'bundle_needed_date' => null,
            ])->values(),
            'already_invoiced' => Invoice::where('lead_id', $lead->id)->blocksLeadCodeReuse()->exists(),
        ]);
    }

    /**
     * Create a pre-invoice from the admin's checkout cart.
     */
    public function store(StorePreInvoiceRequest $request): JsonResponse
    {
        abort_unless(SaleAccess::canCreatePreInvoice(auth('admin-api')->user()), 403);

        $invoice = (new CreatePreInvoiceAction)->execute(
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(['invoice' => new PreInvoiceResource($invoice)]);
    }

    /**
     * Sales adds a payment to an existing order (e.g. to reach the conversion
     * threshold). The payment starts pending and is approved by finance later.
     */
    public function addPayment(StoreInvoicePaymentRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeManage($invoice);
        $this->ensureLeadActionable($invoice);

        $invoice = (new AddInvoicePaymentAction)->execute(
            $invoice,
            $request->validated(),
            auth('admin-api')->id(),
        );

        $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent', 'payments.receipt', 'sla', 'latestCredit', 'credits', 'coupons', 'latestCancellationRequest',
        ]);

        return ApiResponse::success(['invoice' => new PreInvoiceResource($invoice)]);
    }

    /**
     * Sales uploads the signed SLA file, which marks the customer as approved.
     */
    public function uploadSla(UploadInvoiceSlaRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeManage($invoice);
        $this->ensureLeadActionable($invoice);

        $invoice = (new UploadInvoiceSlaAction)->execute($invoice, (int) $request->validated()['media_id']);

        $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent', 'payments.receipt', 'sla', 'latestCredit', 'credits', 'coupons', 'latestCancellationRequest',
        ]);

        return ApiResponse::success(['invoice' => new PreInvoiceResource($invoice)]);
    }

    /**
     * The «فرم تعهد سفارش» (order commitment form) as a printable PDF. The admin
     * prints it, signs it, and re-uploads the signed copy via the SLA endpoint.
     */
    public function commitmentForm(Invoice $invoice): Response
    {
        $this->authorizeView($invoice);

        $pdf = (new PreInvoicePdf)->commitmentForm($invoice);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="commitment-form-'.$invoice->pre_invoice_code.'.pdf"',
        ]);
    }

    /**
     * Download the pre-invoice/invoice as a printable PDF. The title is derived
     * from the conversion state (پیش فاکتور vs فاکتور فروش).
     */
    public function invoicePdf(Invoice $invoice): Response
    {
        $this->authorizeView($invoice);

        $pdf = (new InvoicePdf)->render($invoice);
        $prefix = $invoice->status?->isInvoice() ? 'invoice' : 'pre-invoice';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$prefix.'-'.$invoice->pre_invoice_code.'.pdf"',
        ]);
    }

    /**
     * Sales requests cancellation of a pre-invoice. Finance must approve it
     * before the invoice is actually cancelled and the wallet is refunded.
     */
    public function cancel(CancelPreInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $this->authorizeManage($invoice);
        $this->ensureLeadActionable($invoice);

        $cancellationRequest = $invoice->status === InvoiceStatus::PreInvoice
            ? (new AutoCancelPreInvoiceAction)->execute(
                $invoice,
                (int) $request->validated()['rejection_reason_id'],
                $request->validated()['rejection_notes'] ?? null,
                auth('admin-api')->id(),
            )
            : (new RequestInvoiceCancellationAction)->execute(
                $invoice,
                (int) $request->validated()['rejection_reason_id'],
                $request->validated()['rejection_notes'] ?? null,
                auth('admin-api')->id(),
            );

        $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent', 'payments.receipt', 'sla', 'latestCredit', 'credits', 'coupons', 'latestCancellationRequest',
        ]);

        return ApiResponse::success([
            'cancellation_request' => new InvoiceCancellationRequestResource($cancellationRequest->load(['requester', 'decider'])),
            'invoice' => new PreInvoiceResource($invoice),
        ]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->authorizeView($invoice);

        $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent', 'payments.receipt', 'sla', 'latestCredit', 'credits', 'coupons', 'latestCancellationRequest',
        ]);

        return ApiResponse::success(['invoice' => new PreInvoiceResource($invoice)]);
    }

    /**
     * Advance the invoice along its lifecycle. Reaching `finance_approved`
     * commits the order to production.
     */
    public function transitionStatus(TransitionInvoiceStatusRequest $request, Invoice $invoice): JsonResponse
    {
        $target = InvoiceStatus::from($request->validated()['status']);

        abort_unless(SaleAccess::canTransitionInvoiceStatus(auth('admin-api')->user(), $invoice, $target), 403);
        $this->ensureLeadActionable($invoice);

        if ($target === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'برای لغو سفارش باید درخواست لغو ثبت شود و مالی آن را تایید کند.',
            ]);
        }

        $invoice = (new TransitionInvoiceStatusAction)->execute(
            $invoice,
            $target,
            auth('admin-api')->id(),
        );

        $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent', 'payments.receipt', 'sla', 'latestCredit', 'credits', 'coupons', 'latestCancellationRequest',
        ]);

        return ApiResponse::success(['invoice' => new PreInvoiceResource($invoice)]);
    }

    /**
     * Live cart preview: selection-aware unit price, MOQ, supplier capacity,
     * material readiness and the production-aware earliest delivery date.
     * Nothing is persisted.
     */
    public function preview(PreInvoicePreviewRequest $request): JsonResponse
    {
        abort_unless(SaleAccess::canPreviewPreInvoice(auth('admin-api')->user()), 403);

        $pricing = new PreInvoicePricingCalculator;
        $leadTime = new LeadTimeCalculator;
        $explosion = new BundleMaterialExplosion;
        $capacityChecker = new SupplierCapacityChecker;
        $resolvedCoupons = (new ResolveCouponCodesAction)->execute($request->validated('coupon_codes') ?? []);

        $items = [];
        $extraFeesTotal = 0.0;

        foreach ($request->validated()['items'] as $index => $row) {
            $bundle = Bundle::findOrFail($row['bundle_id']);
            $resolver = BundleSelectionResolver::fromArray($row['selections'] ?? []);
            $quantity = (float) $row['quantity'];
            $timing = DeliveryTiming::from($row['delivery_timing']);

            $calculated = $pricing->calculate($bundle, $resolver);
            $requiredMoq = $calculated['required_moq'];
            $unitPrice = $calculated['unit_price'];

            $materials = $explosion->explode($bundle, $resolver, (int) $quantity);
            $shortfalls = $capacityChecker->shortfalls($materials);
            $supplyDays = $leadTime->calculate($bundle, $quantity, $timing, $resolver);
            $missingLeadTime = $supplyDays === null;
            $unavailableProducts = $missingLeadTime
                ? $leadTime->unavailableProducts($bundle, $quantity, $timing, $resolver)
                : [];
            $missingProcessTime = $bundle->assemble_time === null;

            $items[] = [
                'index' => $index,
                'bundle_id' => $bundle->id,
                'quantity' => $quantity,
                'delivery_timing' => $timing->value,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
                'extra_fees_percent' => $calculated['extra_fees_percent'],
                'extra_fees_amount' => $calculated['extra_fees_amount'],
                'required_moq' => $requiredMoq,
                'below_moq' => $requiredMoq !== null && $quantity < $requiredMoq,
                'missing_pricing' => $calculated['missing_product_ids'] !== [],
                'exceeds_capacity' => $shortfalls !== [] || $missingLeadTime,
                'capacity_shortfalls' => $shortfalls,
                'missing_lead_time' => $missingLeadTime,
                'normal_days' => $leadTime->calculate($bundle, $quantity, DeliveryTiming::Normal, $resolver),
                'vip_days' => $leadTime->calculate($bundle, $quantity, DeliveryTiming::Vip, $resolver),
                'missing_process_time' => $missingProcessTime,
                'material_ready_date' => null,
                'production_ready_date' => null,
                'earliest_date' => null,
                'over_horizon' => false,
                'unavailable_reason' => $this->unavailableReasons(
                    $calculated,
                    $shortfalls,
                    $requiredMoq,
                    $quantity,
                    $unavailableProducts,
                    $missingProcessTime,
                ),
                // internal
                '_materials' => $materials,
                '_supply_days' => (int) ($supplyDays ?? 0),
                '_assemble_time' => $bundle->assemble_time,
            ];

            $extraFeesTotal += $calculated['extra_fees_amount'] * $quantity;
        }

        $this->simulateProduction($items);

        $items = array_map(function (array $item) {
            unset($item['index'], $item['_materials'], $item['_supply_days'], $item['_assemble_time']);

            return $item;
        }, $items);

        return ApiResponse::success([
            'items' => $items,
            'coupons' => $resolvedCoupons['coupons']->map(fn ($coupon) => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'amount' => (float) $coupon->amount,
            ])->values(),
            'totals' => $this->totals($items, $request, $resolvedCoupons['discount_amount'], $extraFeesTotal),
        ]);
    }

    /**
     * Fill production capacity for the cart's items in ascending supply lead
     * time, then set each item's production/earliest date. Production starts
     * after `material_ready_date + buffer_days` (the process/buffer gap).
     * In-memory only.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    protected function simulateProduction(array &$items): void
    {
        $simulator = (new ProductionCapacitySimulator((int) config('production.horizon_days', 60)))->load();
        $bufferDays = (int) config('production.buffer_days', 1);

        $order = array_keys($items);
        usort($order, fn ($a, $b) => $items[$a]['_supply_days'] <=> $items[$b]['_supply_days']);

        foreach ($order as $i) {
            // The supplier can't cover the item (capacity shortfall or no lead
            // time), so there is no meaningful material-ready date. Still
            // surface production availability so the reason list is complete.
            if ($items[$i]['exceeds_capacity']) {
                $productionStart = Carbon::today()->addDays($bufferDays);
                $requiredCapacity = (int) round(($items[$i]['_assemble_time'] ?? 0) * $items[$i]['quantity']);

                if (! $simulator->canConsume($requiredCapacity, $productionStart)) {
                    $items[$i]['over_horizon'] = true;

                    $from = JalaliDate::toJalaliDate($productionStart);

                    $items[$i]['unavailable_reason'][] = $simulator->hasSlots()
                        ? "ظرفیت تولید در بازه {$from} برای این سفارش کافی نیست."
                        : "شیفت تولید در تاریخ {$from} باز نیست.";
                }

                continue;
            }

            $covered = $this->warehouseCovers($items[$i]['_materials']);
            $materialReady = $covered
                ? Carbon::today()
                : Carbon::today()->addDays($items[$i]['_supply_days']);

            $items[$i]['material_ready_date'] = JalaliDate::toJalaliDate($materialReady);

            if ($items[$i]['missing_process_time'] || $items[$i]['missing_pricing']) {
                continue;
            }

            $productionStart = $materialReady->copy()->addDays($bufferDays);
            $requiredCapacity = (int) round($items[$i]['_assemble_time'] * $items[$i]['quantity']);
            $completion = $simulator->consume($requiredCapacity, $productionStart);

            if ($completion === null) {
                $items[$i]['over_horizon'] = true;

                $from = JalaliDate::toJalaliDate($productionStart);

                $items[$i]['unavailable_reason'][] = $simulator->hasSlots()
                    ? "ظرفیت تولید در بازه {$from} برای این سفارش کافی نیست."
                    : "شیفت تولید در تاریخ {$from} باز نیست.";

                continue;
            }

            $items[$i]['production_ready_date'] = JalaliDate::toJalaliDate($completion);
            $items[$i]['earliest_date'] = JalaliDate::toJalaliDate($completion);
        }
    }

    /**
     * Human-readable reasons why a preview line cannot be fulfilled.
     *
     * @param  array{missing_product_ids: array<int, int>}  $calculated
     * @param  array<int, array{product_id: int, product_name: string, required: int, available: int}>  $shortfalls
     * @param  array<int, array{product: Product, reason: string, required: float, max: float|null}>  $unavailableProducts
     * @return array<int, string>
     */
    protected function unavailableReasons(
        array $calculated,
        array $shortfalls,
        ?int $requiredMoq,
        float $quantity,
        array $unavailableProducts,
        bool $missingProcessTime,
    ): array {
        $reasons = [];

        if ($calculated['missing_product_ids'] !== []) {
            $reasons[] = 'قیمت برخی از کالاهای این محصول مشخص نیست.';
        }

        if ($missingProcessTime) {
            $reasons[] = 'زمان مونتاژ این محصول مشخص نیست.';
        }

        if ($requiredMoq !== null && $quantity < $requiredMoq) {
            $reasons[] = "حداقل سفارش این محصول {$requiredMoq} عدد است.";
        }

        foreach ($shortfalls as $shortfall) {
            $reasons[] = "ظرفیت تامین کالای {$shortfall['product_name']} {$shortfall['available']} عدد باقی مانده است.";
        }

        foreach ($unavailableProducts as $row) {
            $name = $row['product']->displayName();

            $reasons[] = match ($row['reason']) {
                'no_supplier' => "تامین‌کننده‌ای برای کالای {$name} انتخاب نشده است.",
                'no_quote' => "قیمت تامین کالای {$name} مشخص نیست.",
                'no_lead_time' => "زمان تامین کالای {$name} مشخص نیست.",
                'capacity' => $row['max'] !== null
                    ? "حداکثر تامین کالای {$name} ".(int) $row['max'].' عدد است.'
                    : "ظرفیت تامین کالای {$name} برای ".(int) $row['required'].' عدد کافی نیست.',
                default => "زمان تامین کالای {$name} مشخص نیست.",
            };
        }

        return array_values(array_unique($reasons));
    }

    /**
     * Whether every material is covered by the stock of its destination
     * warehouse (the product's depot warehouse, or the main warehouse).
     *
     * @param  array<int, array{product_id: int, quantity: int}>  $materials
     */
    protected function warehouseCovers(array $materials): bool
    {
        foreach ($materials as $material) {
            $warehouse = Product::find($material['product_id'])?->destinationWarehouse();

            if (! $warehouse) {
                return false;
            }

            $stock = WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_id', $material['product_id'])
                ->first();

            if (($stock?->available() ?? 0) < $material['quantity']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Cart totals. The subtotal + VIP amount are always known; the sale-method
     * amount, tax and total need the checkout's `sale_method`.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, mixed>
     */
    protected function totals(array $items, PreInvoicePreviewRequest $request, float $discountAmount = 0.0, float $extraFeesAmount = 0.0): array
    {
        $calculator = new PreInvoiceTotalsCalculator;

        $lines = array_map(fn (array $item) => [
            'line_total' => $item['line_total'],
            'delivery_timing' => $item['delivery_timing'],
        ], $items);

        $saleMethodValue = $request->validated('sale_method');
        $walletAmount = round((float) ($request->validated('wallet_amount') ?? 0), 2);

        if ($saleMethodValue === null) {
            return [
                'items_subtotal' => round(array_sum(array_column($lines, 'line_total')), 2),
                'vip_amount' => round($calculator->vipAmount($lines), 2),
                'sale_method_amount' => null,
                'tax_amount' => null,
                'discount_amount' => round($discountAmount, 2),
                'extra_fees_amount' => round($extraFeesAmount, 2),
                'total' => null,
                'remaining_after_coupons' => null,
                'wallet_amount' => $walletAmount,
                'remaining_after_wallet' => null,
                'advance_amount' => null,
                'remaining_amount' => null,
                'complete' => false,
            ];
        }

        $totals = $calculator->calculate($lines, (string) $saleMethodValue, $discountAmount);
        $remainingAfterCoupons = round(max(0, $totals['total'] - $totals['discount_amount']), 2);

        return [
            ...$totals,
            'extra_fees_amount' => round($extraFeesAmount, 2),
            'remaining_after_coupons' => $remainingAfterCoupons,
            'wallet_amount' => $walletAmount,
            'remaining_after_wallet' => round(max(0, $remainingAfterCoupons - $walletAmount), 2),
            'complete' => true,
        ];
    }
}
