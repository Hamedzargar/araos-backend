<?php

namespace App\Support;

use App\Models\Invoice;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Renders the «فرم تعهد سفارش» (order commitment form) to a PDF. Uses mPDF with
 * the bundled Vazirmatn font so Persian text (RTL + shaping) renders correctly.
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

        $defaultConfig = (new ConfigVariables)->getDefaults();
        $defaultFontConfig = (new FontVariables)->getDefaults();

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'directionality' => 'rtl',
            'fontDir' => array_merge($defaultConfig['fontDir'], [resource_path('fonts')]),
            'fontdata' => $defaultFontConfig['fontdata'] + [
                'vazirmatn' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                ],
            ],
            'default_font' => 'vazirmatn',
        ]);

        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = true;
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
