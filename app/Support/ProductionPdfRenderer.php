<?php

namespace App\Support;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class ProductionPdfRenderer
{
    public function render(string $html): string
    {
        $mpdf = new Mpdf(PdfFonts::mpdfConfig());

        $mpdf->autoScriptToLang = true;
        $mpdf->autoLangToFont = false;
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }
}
