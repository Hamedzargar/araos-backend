<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductionUnitStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductionBarcodeReportUnitResource;
use App\Models\ProductionUnit;
use App\Support\ApiResponse;
use App\Support\ProductionBarcodeReportPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ProductionBarcodeReportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $this->validated($request);

        $base = $this->baseQuery($data);
        $metrics = $this->metrics($base);

        $units = (clone $base)
            ->with([
                'batch.slot',
                'batch.invoiceItem.bundle',
                'batch.invoiceItem.invoice',
                'qcPassedBy',
                'assembledBy',
            ])
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('assemble_barcode', 'like', "%{$data['search']}%")
                    ->orWhereHas('batch.invoiceItem.bundle', fn ($bundle) => $bundle->where('name', 'like', "%{$data['search']}%"))
            ))
            ->when(($data['scan_status'] ?? null) === 'scanned', fn ($q) => $q->where('status', ProductionUnitStatus::QcPassed->value))
            ->when(($data['scan_status'] ?? null) === 'unscanned', fn ($q) => $q->where('status', '!=', ProductionUnitStatus::QcPassed->value))
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 25));

        return ProductionBarcodeReportUnitResource::collection($units)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($units), ['metrics' => $metrics]),
        ]);
    }

    public function pdf(Request $request): Response
    {
        $data = $this->validated($request);

        $units = $this->baseQuery($data)
            ->with([
                'batch.slot',
                'batch.invoiceItem.bundle',
                'batch.invoiceItem.invoice',
                'qcPassedBy',
                'assembledBy',
            ])
            ->orderBy('id')
            ->get();

        $invoice = $units->first()?->batch?->invoiceItem?->invoice;
        $pdf = (new ProductionBarcodeReportPdf)->render($units, $this->metrics($this->baseQuery($data)), $invoice);

        $filename = 'barcode-report-'.($invoice?->pre_invoice_code ?: $invoice?->id ?: 'all').'.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    protected function validated(Request $request): array
    {
        return $request->validate([
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'pre_invoice_code' => ['nullable', 'string', 'max:255'],
            'search' => ['nullable', 'string', 'max:255'],
            'scan_status' => ['nullable', Rule::in(['scanned', 'unscanned'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    protected function baseQuery(array $data)
    {
        return ProductionUnit::query()
            ->when(isset($data['invoice_id']), fn ($q) => $q->whereHas(
                'batch.invoiceItem',
                fn ($item) => $item->where('invoice_id', (int) $data['invoice_id'])
            ))
            ->when(isset($data['pre_invoice_code']), fn ($q) => $q->whereHas(
                'batch.invoiceItem.invoice',
                fn ($invoice) => $invoice->where('pre_invoice_code', $data['pre_invoice_code'])
            ));
    }

    protected function metrics($base): array
    {
        $total = (clone $base)->count();
        $produced = (clone $base)->whereIn('status', [
            ProductionUnitStatus::Assembled->value,
            ProductionUnitStatus::QcPassed->value,
        ])->count();
        $notProduced = (clone $base)->where('status', ProductionUnitStatus::Queued->value)->count();
        $scanned = (clone $base)->where('status', ProductionUnitStatus::QcPassed->value)->count();

        return [
            'total_barcodes' => $total,
            'produced' => $produced,
            'not_produced' => $notProduced,
            'scanned' => $scanned,
            'scrapped' => (clone $base)->where('status', ProductionUnitStatus::Scrap->value)->count(),
            'stopped' => (clone $base)->where('status', ProductionUnitStatus::Stopped->value)->count(),
            'progress_percent' => $total > 0 ? (int) round($scanned / $total * 100) : 0,
        ];
    }
}
