<?php

namespace App\Support;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;

/**
 * Shared mPDF font configuration.
 *
 * - Persian/RTL PDFs use the YekanBakh Fanum family.
 * - English/LTR PDFs use the non-Fanum YekanBakh family.
 * - Regular, semibold, and bold weights are registered.
 */
class PdfFonts
{
    /**
     * @return array<string, mixed>
     */
    public static function mpdfConfig(bool $latin = false): array
    {
        $defaultConfig = (new ConfigVariables)->getDefaults();
        $defaultFontConfig = (new FontVariables)->getDefaults();

        $fontdata = $defaultFontConfig['fontdata'] + [
            'yekanbakh' => [
                'R' => 'YEKANBAKHFANUM-REGULAR.TTF',
                'B' => 'YEKANBAKHFANUM-BOLD.TTF',
                'I' => 'YEKANBAKHFANUM-REGULAR.TTF',
                'BI' => 'YEKANBAKHFANUM-BOLD.TTF',
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ],
            'yekanbakh_semibold' => [
                'R' => 'YEKANBAKHFANUM-SEMIBOLD.TTF',
                'B' => 'YEKANBAKHFANUM-BOLD.TTF',
                'I' => 'YEKANBAKHFANUM-SEMIBOLD.TTF',
                'BI' => 'YEKANBAKHFANUM-BOLD.TTF',
                'useOTL' => 0xFF,
                'useKashida' => 75,
            ],
            'yekanbakh_latin' => [
                'R' => 'YEKANBAKH-REGULAR.TTF',
                'B' => 'YEKANBAKH-BOLD.TTF',
                'I' => 'YEKANBAKH-REGULAR.TTF',
                'BI' => 'YEKANBAKH-BOLD.TTF',
            ],
            'yekanbakh_latin_semibold' => [
                'R' => 'YEKANBAKH-SEMIBOLD.TTF',
                'B' => 'YEKANBAKH-BOLD.TTF',
                'I' => 'YEKANBAKH-SEMIBOLD.TTF',
                'BI' => 'YEKANBAKH-BOLD.TTF',
            ],
        ];

        return [
            'mode' => 'utf-8',
            'format' => 'A4',
            'directionality' => $latin ? 'ltr' : 'rtl',
            'fontDir' => array_merge($defaultConfig['fontDir'], [resource_path('fonts')]),
            'fontdata' => $fontdata,
            'default_font' => $latin ? 'yekanbakh_latin' : 'yekanbakh',
        ];
    }
}
