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
        ]);

        $invoices = Invoice::query()
            ->where(function ($q) {
                $q->whereHas('productionBatches', fn ($batch) => $batch
                    ->where('status', ProductionBatchStatus::Completed->value)
                    ->whereNotNull('delivered_to_delivery_at'))
                    ->orWhereHas('customerDelivery');
            })
            ->with(['customer', 'items', 'productionBatches', 'customerDelivery.creator'])
            ->when(($data['status'] ?? null) === 'pending', fn ($q) => $q
                ->where('status', '!=', InvoiceStatus::Completed->value)
                ->whereHas('productionBatches', fn ($batch) => $batch
                    ->where('status', ProductionBatchStatus::Completed->value)
                    ->whereNotNull('delivered_to_delivery_at')))
            ->when(($data['status'] ?? null) === 'delivered', fn ($q) => $q
                ->where('status', InvoiceStatus::Completed->value))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('pre_invoice_code', 'like', "%{$data['search']}%")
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

    public function show(Invoice $invoice): JsonResponse
    {
        $invoice->load(['customer', 'items', 'productionBatches', 'customerDelivery.creator']);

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
