<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionLine;
use App\Enums\ProductionShift;
use App\Enums\ProductionUnitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductionFinalizedBatchResource;
use App\Models\ProductionBatch;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ProductionFinalizedBatchController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'date' => ['nullable', new JalaliDateRule],
            'shift' => ['nullable', Rule::enum(ProductionShift::class)],
            'production_line' => ['nullable', Rule::enum(ProductionLine::class)],
            'delivery_status' => ['nullable', Rule::in(['delivered', 'pending'])],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $date = isset($data['date']) ? JalaliDate::parseDateInput($data['date']) : null;

        $batches = ProductionBatch::query()
            ->where('status', ProductionBatchStatus::Completed->value)
            ->with([
                'slot',
                'invoiceItem.bundle',
                'invoiceItem.invoice.customer',
                'completedBy',
                'deliveredToDeliveryBy',
                'productionStops',
            ])
            ->withCount([
                'units as healthy_units_count' => fn ($q) => $q->where('status', ProductionUnitStatus::QcPassed->value),
                'units as assembled_units_count' => fn ($q) => $q->whereIn('status', [
                    ProductionUnitStatus::Assembled->value,
                    ProductionUnitStatus::QcPassed->value,
                ]),
                'scraps as scrap_records_count',
            ])
            ->withSum('scraps as scrapped_quantity', 'quantity')
            ->when($date !== null, fn ($q) => $q->whereHas('slot', fn ($slot) => $slot->whereDate('date', $date->toDateString())))
            ->when(isset($data['shift']), fn ($q) => $q->whereHas('slot', fn ($slot) => $slot->where('shift', (int) $data['shift'])))
            ->when(isset($data['production_line']), fn ($q) => $q->where('production_line', (int) $data['production_line']))
            ->when(($data['delivery_status'] ?? null) === 'delivered', fn ($q) => $q->whereNotNull('delivered_to_delivery_at'))
            ->when(($data['delivery_status'] ?? null) === 'pending', fn ($q) => $q->whereNull('delivered_to_delivery_at'))
            ->when(isset($data['invoice_id']), fn ($q) => $q->whereHas('invoiceItem', fn ($item) => $item->where('invoice_id', (int) $data['invoice_id'])))
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 15));

        return ProductionFinalizedBatchResource::collection($batches);
    }
}
