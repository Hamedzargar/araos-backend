<?php

namespace App\Support;

use App\Models\ProductionBatch;

/**
 * Renders the per-package production barcode cards (A4 portrait) for a batch:
 * one card per unit, each with a unique linear barcode (Code128) and its text.
 */
class ProductionBarcodePdf
{
    public function cards(ProductionBatch $batch): string
    {
        $batch->load(['invoiceItem.bundle', 'invoiceItem.invoice.customer', 'units']);

        $html = view('production.barcode-cards', [
            'units' => $batch->units,
            'bundleName' => $batch->invoiceItem?->bundle?->name,
            'invoiceNumber' => $batch->invoiceItem?->invoice_id,
            'customerName' => $batch->invoiceItem?->invoice?->customer?->legal_name,
        ])->render();

        return (new ProductionPdfRenderer)->render($html);
    }
}
