<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\ImportLeadsAction;
use App\Enums\InteractionType;
use App\Enums\LeadType;
use App\Enums\OrganizationalUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\ImportLeadsRequest;
use App\Models\InputSource;
use App\Support\ApiResponse;
use App\Support\LeadAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeadImportController extends Controller
{
    /**
     * Download the .xlsx template for bulk marketing lead creation.
     */
    public function template(Request $request): BinaryFileResponse
    {
        abort_unless(LeadAccess::canUpload($request->user()), 403);

        $path = $this->buildTemplate();

        return response()
            ->download($path, 'lead-import-template.xlsx')
            ->deleteFileAfterSend(true);
    }

    /**
     * Import marketing leads from an uploaded .xlsx file.
     *
     * Leads follow the normal add-lead path (including second-lead detection),
     * so they are not bypassing evaluation. Duplicates are skipped; rows are
     * processed independently (partial success).
     */
    public function import(ImportLeadsRequest $request): JsonResponse
    {
        abort_unless(LeadAccess::canUpload($request->user()), 403);

        $summary = (new ImportLeadsAction)->execute($request->file('file')->getRealPath());

        return ApiResponse::success($summary);
    }

    private function buildTemplate(): string
    {
        $headers = [
            'نام تجاری',
            'واحد سازمانی',
            'نام و نام خانوادگی رابط',
            'شماره تماس رابط',
            'نوع لید',
            'نوع تعامل',
            'کانال ورودی',
            'یادداشت',
            'معرف',
            'شماره تماس معرف',
            'نام کانال دیگر',
        ];

        $sampleRows = [
            [
                'شرکت نمونه الف',
                'مارکتینگ',
                'علی رضایی',
                '09120000001',
                'دریافت',
                'تلفنی',
                'اینستاگرام',
                'یادداشت نمونه',
                null,
                null,
                null,
            ],
            [
                'استارتاپ نمونه',
                'فروش',
                'سارا محمدی',
                '09120000002',
                'ارسال',
                'حضوری',
                'وب‌سایت',
                null,
                null,
                null,
                null,
            ],
            [
                'شرکت معرفی‌شده',
                'منابع انسانی',
                'رضا کریمی',
                '09120000003',
                'دریافت',
                'تلفنی',
                'معرفی مشتریان',
                null,
                'مریم احمدی',
                '09120000004',
                null,
            ],
            [
                'شرکت کانال دیگر',
                'بازرگانی',
                'حسین نوری',
                '09120000005',
                'ارسال',
                'مستقیم از طریق کانال',
                'سایر',
                null,
                null,
                null,
                'نمایشگاه',
            ],
        ];

        $spreadsheet = new Spreadsheet;

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('لیدها');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($sampleRows, null, 'A2');
        $this->styleHeader($sheet, count($headers));
        $this->setColumnWidths($sheet);
        $this->markTextColumns($sheet);
        $sheet->freezePane('A2');

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A2:{$lastColumn}5")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFFFF7E0');

        $help = $spreadsheet->createSheet();
        $help->setTitle('راهنما');
        $help->fromArray([
            ['کلید انگلیسی', 'برچسب فارسی', 'الزامی', 'توضیح'],
            ['trade_name', 'نام تجاری', 'بله', 'نام برند/سازمان'],
            ['organizational_unit', 'واحد سازمانی', 'بله', 'مقدار انگلیسی یا برچسب فارسی (شیت «مقادیر مجاز»)'],
            ['full_name', 'نام و نام خانوادگی رابط', 'بله', 'نام کامل شخص رابط'],
            ['phone', 'شماره تماس رابط', 'خیر', 'شماره تماس رابط'],
            ['lead_type', 'نوع لید', 'بله', 'pull/دریافت یا push/ارسال'],
            ['interaction_type', 'نوع تعامل', 'بله', 'phone/تلفنی، in_person/حضوری، direct/مستقیم از طریق کانال'],
            ['input_source', 'کانال ورودی', 'بله', 'نام کانال (شیت «مقادیر مجاز»)'],
            ['note', 'یادداشت', 'خیر', 'یادداشت اختیاری'],
            ['referrer_name', 'معرف', 'شرطی', 'وقتی کانال ورودی نیاز به معرف دارد'],
            ['referrer_phone', 'شماره تماس معرف', 'شرطی', 'وقتی کانال ورودی نیاز به معرف دارد'],
            ['other_channel_name', 'نام کانال دیگر', 'شرطی', 'وقتی کانال ورودی «سایر» است'],
            ['', '', '', ''],
            ['توجه', '', '', 'ردیف‌های نمونه (زردرنگ) را قبل از آپلود حذف کنید.'],
            ['توجه', '', '', 'لیدهای واردشده مسیر عادی ارزیابی را طی می‌کنند (ارزیابی دور زده نمی‌شود).'],
            ['توجه', '', '', 'اگر مشتری و واحد سازمانی از قبل مذاکره‌کننده داشته باشد، لید به‌صورت «لید دوم» ثبت می‌شود.'],
        ], null, 'A1');
        $this->styleHeader($help, 4);
        $help->getColumnDimension('A')->setWidth(28);
        $help->getColumnDimension('B')->setWidth(28);
        $help->getColumnDimension('C')->setWidth(14);
        $help->getColumnDimension('D')->setWidth(70);

        $values = $spreadsheet->createSheet();
        $values->setTitle('مقادیر مجاز');
        $values->fromArray([
            ['نوع فیلد', 'مقدار قابل قبول (انگلیسی)', 'برچسب فارسی'],
        ], null, 'A1');

        $rows = [];

        foreach (LeadType::cases() as $case) {
            $rows[] = ['نوع لید', $case->value, $case->label()];
        }

        foreach (InteractionType::cases() as $case) {
            $rows[] = ['نوع تعامل', $case->value, $case->label()];
        }

        foreach (OrganizationalUnit::cases() as $case) {
            $rows[] = ['واحد سازمانی', $case->value, $case->label()];
        }

        foreach (InputSource::query()->orderBy('id')->get(['name', 'description']) as $source) {
            $rows[] = ['کانال ورودی', $source->name, $source->description ?? ''];
        }

        $values->fromArray($rows, null, 'A2');
        $this->styleHeader($values, 3);
        $values->getColumnDimension('A')->setWidth(20);
        $values->getColumnDimension('B')->setWidth(36);
        $values->getColumnDimension('C')->setWidth(60);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'lead_import_');

        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    private function styleHeader($sheet, int $columnCount): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE8EEF7');
    }

    private function setColumnWidths($sheet): void
    {
        $widths = [
            'A' => 26, 'B' => 20, 'C' => 28, 'D' => 20, 'E' => 16,
            'F' => 24, 'G' => 22, 'H' => 30, 'I' => 20, 'J' => 20, 'K' => 24,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    private function markTextColumns($sheet): void
    {
        foreach (['D', 'J'] as $column) {
            $sheet->getStyle("{$column}2:{$column}1000")
                ->getNumberFormat()
                ->setFormatCode('@');
        }
    }
}
