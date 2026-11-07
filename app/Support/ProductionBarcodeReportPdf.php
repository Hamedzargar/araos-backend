<?php

namespace App\Support;

use App\Models\Invoice;
use Illuminate\Support\Collection;

class ProductionBarcodeReportPdf
{
    public function render(Collection $units, array $metrics, ?Invoice $invoice): string
    {
        $html = view('production.barcode-report', [
            'units' => $units,
            'metrics' => $metrics,
            'invoice' => $invoice,
        ])->render();

        return (new ProductionPdfRenderer)->render($html);
    }
}
