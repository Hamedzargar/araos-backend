<?php

namespace App\Support;

use App\Models\Invoice;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Renders a pre-invoice or invoice as a printable A4 PDF.
 *
 * The title is derived from the conversion state:
 * - pre_invoice -> پیش فاکتور
 * - converted invoice -> فاکتور فروش
 */
class InvoicePdf
{
    public function render(Invoice $invoice): string
    {
        $invoice->load([
            'customer', 'customerUser.user', 'deliveryAddress',
            'items.bundle', 'items.components.product.parent', 'payments',
        ]);

        $html = view('pre-invoice.invoice', ['invoice' => $invoice])->render();

        $mpdf = new Mpdf(PdfFonts::mpdfConfig());
        $mpdf->SetTitle(($invoice->status?->isInvoice() ? 'فاکتور فروش' : 'پیش فاکتور').' - '.$invoice->pre_invoice_code);
        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = false;
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
