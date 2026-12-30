<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\DeliverOrderToCustomerAction;
use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\DeliverOrderRequest;
use App\Http\Resources\CustomerDeliveryResource;
use App\Http\Resources\DeliveryOrderResource;
use App\Models\Invoice;
use App\Support\ApiResponse;
use App\Support\HappyCallAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'delivered'])],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'only_assigned' => ['nullable', Rule::in(['true', 'false', '1', '0'])],
            'qualification_status' => ['nullable', Rule::in(['pending', 'completed'])],
        ]);

        $user = $request->user();
        $canViewAllDeliveries = $user->can('production.deliveries.view')
            || $user->can('production.deliveries.manage');

        $invoices = Invoice::query()
            ->where('status', '!=', InvoiceStatus::Cancelled->value)
            ->where(function ($q) {
                $q->whereHas('productionBatches', fn ($batch) => $batch
                    ->where('status', ProductionBatchStatus::Completed->value)
                    ->whereNotNull('delivered_to_delivery_at'))
                    ->orWhereHas('customerDelivery');
            })
            // sady: کاربران CRM فقط هپی‌کال‌های رسیده به زمان ورود را می‌بینند
            ->when(! $canViewAllDeliveries, fn ($q) => $q->whereHas(
                'happyCall',
                fn ($happyCall) => $happyCall
                    ->where('crm_specialist_id', $user->id)
                    ->where(fn ($w) => $w->whereNull('available_at')->orWhere('available_at', '<=', now())),
            ))
            ->when($request->boolean('only_assigned'), fn ($q) => $q->whereHas(
                'happyCall',
                fn ($happyCall) => $happyCall
                    ->whereNotNull('crm_specialist_id')
                    ->where(fn ($w) => $w->whereNull('available_at')->orWhere('available_at', '<=', now())),
            ))
            // sady: لیست ارزیابی سفارش‌ها فقط سفارش‌های رسیده به زمان ورود را نشان می‌دهد
            ->when($request->filled('qualification_status'), fn ($q) => $q->whereHas(
                'happyCall',
                fn ($happyCall) => $happyCall
                    ->where(fn ($w) => $w->whereNull('available_at')->orWhere('available_at', '<=', now())),
            ))
            ->with(['customer', 'items', 'productionBatches', 'customerDelivery.creator', 'happyCall.crmSpecialist'])
            ->when(($data['status'] ?? null) === 'pending', fn ($q) => $q
                ->where('status', '!=', InvoiceStatus::Completed->value)
                ->whereHas('productionBatches', fn ($batch) => $batch
                    ->where('status', ProductionBatchStatus::Completed->value)
                    ->whereNotNull('delivered_to_delivery_at')))
            ->when(($data['status'] ?? null) === 'delivered', fn ($q) => $q
                ->where('status', InvoiceStatus::Completed->value))
            ->when(($data['qualification_status'] ?? null) === 'pending', fn ($q) => $q
                ->whereNull('qualification_completed_at'))
            ->when(($data['qualification_status'] ?? null) === 'completed', fn ($q) => $q
                ->whereNotNull('qualification_completed_at'))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('pre_invoice_code', 'like', "%{$data['search']}%")
                    ->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$data['search']}%"])
                    ->orWhereHas('customer', fn ($customer) => $customer->where(
                        'legal_name',
                        'like',
                        "%{$data['search']}%",
                    ))
            ))
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 15));

        return DeliveryOrderResource::collection($invoices);
    }

    public function qualificationStats(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAllDeliveries = $user->can('production.deliveries.view')
            || $user->can('production.deliveries.manage');

        $base = Invoice::query()
            ->where('status', InvoiceStatus::Completed->value)
            ->whereHas('happyCall', fn ($happyCall) => $happyCall
                ->whereNotNull('crm_specialist_id')
                ->where(fn ($w) => $w->whereNull('available_at')->orWhere('available_at', '<=', now())))
            ->when(! $canViewAllDeliveries, fn ($q) => $q->whereHas(
                'happyCall',
                fn ($happyCall) => $happyCall->where('crm_specialist_id', $user->id),
            ));

        $total = (clone $base)->count();
        $completed = (clone $base)->whereNotNull('qualification_completed_at')->count();

        return ApiResponse::success([
            'pending' => $total - $completed,
            'completed' => $completed,
            'total' => $total,
        ]);
    }

    public function show(Request $request, Invoice $invoice): JsonResponse
    {
        abort_unless(HappyCallAccess::canAccessInvoice($request->user(), $invoice), 403);

        $invoice->load(['customer', 'items', 'productionBatches', 'customerDelivery.creator', 'happyCall.crmSpecialist']);

        return ApiResponse::success([
            'delivery_order' => new DeliveryOrderResource($invoice),
        ]);
    }

    public function store(DeliverOrderRequest $request, Invoice $invoice): JsonResponse
    {
        $delivery = (new DeliverOrderToCustomerAction)->execute(
            $invoice,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'delivery' => new CustomerDeliveryResource($delivery),
            'delivery_order' => new DeliveryOrderResource(
                $invoice->fresh(['customer', 'items', 'productionBatches', 'customerDelivery.creator']),
            ),
        ]);
    }
}
