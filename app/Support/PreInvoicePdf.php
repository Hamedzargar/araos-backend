<?php

namespace App\Support;

use App\Models\Invoice;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Renders the «فرم تعهد سفارش» (order commitment form) to a PDF. Uses mPDF with
 * the bundled YekanBakh font so Persian text (RTL + shaping) renders correctly.
 */
class PreInvoicePdf
{
    public function commitmentForm(Invoice $invoice): string
    {
        $invoice->load([
            'customer', 'customerUser.user', 'deliveryAddress',
            'items.bundle', 'items.components.product.parent', 'payments',
        ]);

        $html = view('pre-invoice.commitment-form', ['invoice' => $invoice])->render();

        $mpdf = new Mpdf(PdfFonts::mpdfConfig());

        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = false;
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
