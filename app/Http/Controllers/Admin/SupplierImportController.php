<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Supplier\ImportSuppliersAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Supplier\ImportSuppliersRequest;
use App\Models\Supplier;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SupplierImportController extends Controller
{
    /**
     * Download the .xlsx template (creation + completion fields only).
     */
    public function template(): BinaryFileResponse
    {
        $this->authorize('create', Supplier::class);

        $path = $this->buildTemplate();

        return response()
            ->download($path, 'supplier-import-template.xlsx')
            ->deleteFileAfterSend(true);
    }

    /**
     * Import suppliers from an uploaded .xlsx file.
     *
     * Imported suppliers are created as `pending_approval` (assigned admin is
     * left empty and must be set before approval). Duplicates are skipped; rows
     * are processed independently (partial success).
     */
    public function import(ImportSuppliersRequest $request): JsonResponse
    {
        $this->authorize('create', Supplier::class);

        $summary = (new ImportSuppliersAction)->execute($request->file('file')->getRealPath());

        $actor = Notifier::actor();
        $recipients = Notifier::withPermission('supply.manager', 'supply.printed-manager');

        if ($actor) {
            $recipients->push($actor);
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::supplierImportFinished($summary, $actor),
            $actor,
        );

        return ApiResponse::success($summary);
    }

    private function buildTemplate(): string
    {
        $headers = [
            'نوع تامین‌کننده',
            'نام حقوقی',
            'نام حقیقی',
            'نام رابط',
            'موبایل رابط',
            'آدرس دفتر مرکزی',
            'دسته‌بندی‌ها',
            'حوزه‌های کاری',
            'شناسه ملی',
            'کد ملی',
            'کد اقتصادی',
            'تلفن ثابت',
            'آدرس انبار',
            'نام مدیر مالی',
            'موبایل مدیر مالی',
            'نام بانک',
            'صاحب حساب',
            'شماره حساب',
            'شماره کارت',
            'شماره شبا',
            'کد سپیدار',
        ];

        $sampleRows = [
            [
                'حقوقی',
                'شرکت چاپ و بسته‌بندی آرین',
                null,
                'علی رضایی',
                '09120001001',
                'تهران، خیابان نمونه، پلاک ۱',
                'بازرگانی',
                'چاپ و شخصی‌سازی، جعبه و بسته‌بندی',
                '10101010101',
                null,
                '201010101010',
                '021-12345678',
                'تهران، شهرک صنعتی نمونه',
                'رضا کریمی',
                '09120001003',
                'بانک ملت',
                'شرکت چاپ و بسته‌بندی آرین',
                '1234567890',
                '6037991234567890',
                'IR123456789012345678901234',
                'SEP-1001',
            ],
            [
                'حقیقی',
                null,
                'زهرا موسوی',
                'زهرا موسوی',
                '09120001002',
                'تهران، خیابان نمونه، پلاک ۲',
                'بازرگانی',
                'چاپ و شخصی‌سازی',
                null,
                '0012345678',
                '201010101011',
                '021-12345679',
                'تهران، انبار نمونه',
                'زهرا موسوی',
                '09120001002',
                'بانک صادرات',
                'زهرا موسوی',
                '9876543210',
                '6037991234567891',
                'IR987654321098765432109876',
                'SEP-1002',
            ],
        ];

        $spreadsheet = new Spreadsheet;

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('تامین‌کنندگان');
        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($sampleRows, null, 'A2');
        $this->styleHeader($sheet, count($headers));
        $this->setColumnWidths($sheet);
        $this->markTextColumns($sheet);
        $sheet->freezePane('A2');

        $lastColumn = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A2:{$lastColumn}3")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFFFF7E0');

        $help = $spreadsheet->createSheet();
        $help->setTitle('راهنما');
        $help->fromArray([
            ['کلید انگلیسی', 'برچسب فارسی', 'الزامی', 'توضیح'],
            ['nature', 'نوع تامین‌کننده', 'بله', 'legal (حقوقی) یا natural (حقیقی)'],
            ['legal_name', 'نام حقوقی', 'برای حقوقی', 'نام شرکت/شخص حقوقی'],
            ['supplier_name', 'نام حقیقی', 'برای حقیقی', 'نام و نام خانوادگی شخص حقیقی'],
            ['supplier_sepidar_code', 'کد سپیدار', 'بله', 'کد سپیدار تامین‌کننده (یکتا، برای تکمیل پروفایل)'],
            ['contact_name', 'نام رابط', 'بله', 'نام شخص رابط'],
            ['contact_mobile', 'موبایل رابط', 'بله', 'شماره موبایل رابط'],
            ['head_office_address', 'آدرس دفتر مرکزی', 'بله', 'آدرس دفتر مرکزی'],
            ['category_names', 'دسته‌بندی‌ها', 'برای تکمیل پروفایل', 'نام دسته‌بندی‌ها با کاما جدا شود'],
            ['work_area_names', 'حوزه‌های کاری', 'برای تکمیل پروفایل', 'نام حوزه‌های کاری با کاما جدا شود'],
            ['national_id', 'شناسه ملی', 'برای حقوقی', 'شناسه ملی شرکت (فقط برای حقوقی)'],
            ['national_code', 'کد ملی', 'برای حقیقی', 'کد ملی شخص حقیقی (فقط برای حقیقی)'],
            ['economic_code', 'کد اقتصادی', 'بله', 'کد اقتصادی'],
            ['landline', 'تلفن ثابت', 'بله', 'شماره تلفن ثابت'],
            ['warehouse_address', 'آدرس انبار', 'بله', 'آدرس انبار'],
            ['financial_manager_name', 'نام مدیر مالی', 'بله', 'نام مدیر مالی'],
            ['financial_manager_mobile', 'موبایل مدیر مالی', 'بله', 'شماره موبایل مدیر مالی'],
            ['bank_name', 'نام بانک', 'برای تکمیل پروفایل', 'نام بانک'],
            ['account_holder', 'صاحب حساب', 'برای تکمیل پروفایل', 'نام صاحب حساب'],
            ['account_number', 'شماره حساب', 'برای تکمیل پروفایل', 'شماره حساب'],
            ['card_number', 'شماره کارت', 'برای تکمیل پروفایل', 'شماره کارت'],
            ['sheba_number', 'شماره شبا', 'برای تکمیل پروفایل', 'شماره شبا'],
            ['', '', '', ''],
            ['توجه', '', '', 'دو ردیف نمونه (زردرنگ) را قبل از آپلود حذف کنید.'],
            ['توجه', '', '', 'برای حقوقی فقط شناسه ملی و برای حقیقی فقط کد ملی را پر کنید؛ پر کردن فیلد اشتباه باعث رد همان ردیف می‌شود.'],
        ], null, 'A1');
        $this->styleHeader($help, 4);
        $help->getColumnDimension('A')->setWidth(28);
        $help->getColumnDimension('B')->setWidth(24);
        $help->getColumnDimension('C')->setWidth(18);
        $help->getColumnDimension('D')->setWidth(70);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'supplier_import_');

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
            'A' => 16, 'B' => 28, 'C' => 24, 'D' => 20, 'E' => 18,
            'F' => 34, 'G' => 26, 'H' => 34, 'I' => 18, 'J' => 16,
            'K' => 18, 'L' => 18, 'M' => 30, 'N' => 20, 'O' => 20,
            'P' => 18, 'Q' => 26, 'R' => 20, 'S' => 20, 'T' => 30,
            'U' => 20,
        ];

        foreach ($widths as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
    }

    private function markTextColumns($sheet): void
    {
        foreach (['E', 'I', 'J', 'K', 'L', 'O', 'R', 'S', 'T', 'U'] as $column) {
            $sheet->getStyle("{$column}2:{$column}1000")
                ->getNumberFormat()
                ->setFormatCode('@');
        }
    }
}
