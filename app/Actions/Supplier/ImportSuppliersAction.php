<?php

namespace App\Actions\Supplier;

use App\Http\Requests\Supplier\StoreSupplierRequest;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\SupplierWorkArea;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bulk-import suppliers from an .xlsx sheet.
 *
 * Only creation + completion fields are accepted (no profile-only fields).
 * Imported suppliers are created as `pending_approval` (assigned admin is left
 * empty and must be set before approval). Duplicates are skipped and rows are
 * processed independently, so a bad row never aborts the rest of the file.
 */
class ImportSuppliersAction
{
    /**
     * Canonical column key => accepted header aliases (English keys + Persian labels).
     *
     * @var array<string, array<int, string>>
     */
    public const COLUMNS = [
        'nature' => ['nature', 'نوع', 'نوع تامین‌کننده', 'نوع شخص'],
        'legal_name' => ['legal_name', 'نام حقوقی', 'نام شرکت', 'نام حقوقی/شرکت'],
        'supplier_name' => ['supplier_name', 'نام حقیقی', 'نام تامین‌کننده حقیقی'],
        'supplier_sepidar_code' => ['supplier_sepidar_code', 'کد سپیدار', 'کد سپیدار تامین‌کننده'],
        'contact_name' => ['contact_name', 'نام رابط', 'نام شخص رابط'],
        'contact_mobile' => ['contact_mobile', 'موبایل رابط', 'شماره موبایل', 'موبایل'],
        'head_office_address' => ['head_office_address', 'آدرس دفتر مرکزی', 'آدرس دفتر', 'آدرس مرکزی'],
        'category_names' => ['category_names', 'دسته‌بندی‌ها', 'دسته‌بندی', 'گروه کالا'],
        'work_area_names' => ['work_area_names', 'حوزه‌های کاری', 'حوزه کاری', 'زمینه فعالیت'],
        'national_id' => ['national_id', 'شناسه ملی'],
        'national_code' => ['national_code', 'کد ملی'],
        'economic_code' => ['economic_code', 'کد اقتصادی'],
        'landline' => ['landline', 'تلفن ثابت', 'شماره ثابت'],
        'warehouse_address' => ['warehouse_address', 'آدرس انبار'],
        'financial_manager_name' => ['financial_manager_name', 'نام مدیر مالی'],
        'financial_manager_mobile' => ['financial_manager_mobile', 'موبایل مدیر مالی'],
        'bank_name' => ['bank_name', 'نام بانک'],
        'account_holder' => ['account_holder', 'صاحب حساب'],
        'account_number' => ['account_number', 'شماره حساب'],
        'card_number' => ['card_number', 'شماره کارت'],
        'sheba_number' => ['sheba_number', 'شماره شبا'],
    ];

    /**
     * @return array{total_rows: int, created: int, skipped: int, failed: int, rows: array<int, array<string, mixed>>}
     */
    public function execute(string $filePath): array
    {
        $sheet = $this->firstSheet($filePath);
        $rows = $sheet->toArray(null, true, false, false);

        [$headerIndex, $columnMap] = $this->resolveHeaders($rows);

        $categories = $this->nameMap(SupplierCategory::query()->get(['id', 'name']));
        $workAreas = $this->nameMap(SupplierWorkArea::query()->get(['id', 'name']));

        $summary = [
            'total_rows' => 0,
            'created' => 0,
            'skipped' => 0,
            'failed' => 0,
            'rows' => [],
        ];

        foreach ($rows as $index => $row) {
            if ($index <= $headerIndex || $this->isEmptyRow($row)) {
                continue;
            }

            $summary['total_rows']++;
            $rowNumber = $index + 1;

            $result = $this->importRow($row, $columnMap, $categories, $workAreas);

            $summary['rows'][] = ['row' => $rowNumber] + $result;
            $summary[$result['status']]++;
        }

        return $summary;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<int, string>  $columnMap
     * @param  array<string, int>  $categories
     * @param  array<string, int>  $workAreas
     * @return array<string, mixed>
     */
    private function importRow(array $row, array $columnMap, array $categories, array $workAreas): array
    {
        $values = [];

        foreach ($columnMap as $columnIndex => $key) {
            $values[$key] = $this->cellValue($row[$columnIndex] ?? null);
        }

        $nature = $this->normalizeNature($values['nature'] ?? null);

        $categoryIds = $this->resolveNames($values['category_names'] ?? null, $categories);
        $workAreaIds = $this->resolveNames($values['work_area_names'] ?? null, $workAreas);

        $errors = [];

        if ($categoryIds['missing'] !== []) {
            $errors['category_names'] = ['Unknown category: '.implode(', ', $categoryIds['missing'])];
        }

        if ($workAreaIds['missing'] !== []) {
            $errors['work_area_names'] = ['Unknown work area: '.implode(', ', $workAreaIds['missing'])];
        }

        $errors += $this->natureFieldErrors($nature, $values);

        $payload = [
            'nature' => $nature,
            'legal_name' => $values['legal_name'] ?? null,
            'supplier_name' => $values['supplier_name'] ?? null,
            'supplier_sepidar_code' => $values['supplier_sepidar_code'] ?? null,
            'contact_name' => $values['contact_name'] ?? null,
            'contact_mobile' => $values['contact_mobile'] ?? null,
            'head_office_address' => $values['head_office_address'] ?? null,
            'category_ids' => $categoryIds['ids'],
            'work_area_ids' => $workAreaIds['ids'],
            'national_id' => $values['national_id'] ?? null,
            'national_code' => $values['national_code'] ?? null,
            'economic_code' => $values['economic_code'] ?? null,
            'landline' => $values['landline'] ?? null,
            'warehouse_address' => $values['warehouse_address'] ?? null,
            'financial_manager_name' => $values['financial_manager_name'] ?? null,
            'financial_manager_mobile' => $values['financial_manager_mobile'] ?? null,
        ];

        $bankAccount = $this->bankAccount($values);

        if ($bankAccount !== null) {
            $payload['bank_accounts'] = [$bankAccount];
        }

        $rules = (new StoreSupplierRequest)->rules();
        $rules['supplier_sepidar_code'] = ['nullable', 'string', 'max:255'];

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return [
                'status' => 'failed',
                'name' => $payload['legal_name'] ?? $payload['supplier_name'],
                'errors' => $errors + $validator->errors()->toArray(),
            ];
        }

        if ($errors !== []) {
            return [
                'status' => 'failed',
                'name' => $payload['legal_name'] ?? $payload['supplier_name'],
                'errors' => $errors,
            ];
        }

        if ($this->isDuplicate($payload)) {
            return [
                'status' => 'skipped',
                'reason' => 'duplicate',
                'name' => $payload['legal_name'] ?? $payload['supplier_name'],
            ];
        }

        try {
            $supplier = (new CreateSupplierAction)->execute($payload);
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'name' => $payload['legal_name'] ?? $payload['supplier_name'],
                'errors' => ['row' => [$e->getMessage()]],
            ];
        }

        return [
            'status' => 'created',
            'supplier_id' => $supplier->id,
            'name' => $supplier->name,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isDuplicate(array $payload): bool
    {
        $name = $payload['legal_name'] ?? $payload['supplier_name'] ?? null;

        $conditions = array_filter([
            'name' => filled($name) ? $name : null,
            'national_code' => filled($payload['national_code'] ?? null) ? $payload['national_code'] : null,
            'national_id' => filled($payload['national_id'] ?? null) ? $payload['national_id'] : null,
            'supplier_sepidar_code' => filled($payload['supplier_sepidar_code'] ?? null) ? $payload['supplier_sepidar_code'] : null,
        ], fn ($value) => $value !== null);

        if ($conditions === []) {
            return false;
        }

        return Supplier::query()
            ->where(function ($query) use ($conditions) {
                foreach ($conditions as $column => $value) {
                    $query->orWhere($column, $value);
                }
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>|null
     */
    private function bankAccount(array $values): ?array
    {
        $fields = ['bank_name', 'account_holder', 'account_number', 'card_number', 'sheba_number'];
        $account = [];

        foreach ($fields as $field) {
            $account[$field] = $values[$field] ?? null;
        }

        if (collect($account)->filter(fn ($value) => filled($value))->isEmpty()) {
            return null;
        }

        $account['is_default'] = true;

        return $account;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array{0: int, 1: array<int, string>}
     */
    private function resolveHeaders(array $rows): array
    {
        $lookup = $this->aliasLookup();

        foreach ($rows as $index => $row) {
            $map = [];

            foreach ($row as $columnIndex => $cell) {
                $key = $lookup[$this->normalizeHeader($cell)] ?? null;

                if ($key !== null) {
                    $map[$columnIndex] = $key;
                }
            }

            if ($map !== []) {
                return [$index, $map];
            }
        }

        throw ValidationException::withMessages([
            'file' => ['Header row not found. Use the provided import template.'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function aliasLookup(): array
    {
        $lookup = [];

        foreach (self::COLUMNS as $key => $aliases) {
            foreach ($aliases as $alias) {
                $lookup[$this->normalizeHeader($alias)] = $key;
            }
        }

        return $lookup;
    }

    private function normalizeHeader(mixed $value): string
    {
        return Str::lower(trim((string) $value));
    }

    private function normalizeNature(mixed $value): ?string
    {
        $value = Str::lower(trim((string) $value));

        return match ($value) {
            'legal', 'حقوقی' => 'legal',
            'natural', 'حقیقی' => 'natural',
            default => $value === '' ? null : $value,
        };
    }

    /**
     * Catch the common human mistake of filling the ID that belongs to the
     * other nature: legal suppliers use national_id, natural suppliers use
     * national_code. The wrong field must be empty.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array<int, string>>
     */
    private function natureFieldErrors(?string $nature, array $values): array
    {
        $errors = [];

        if ($nature === 'legal' && filled($values['national_code'] ?? null)) {
            $errors['national_code'] = ['برای شخص حقوقی، کد ملی معتبر نیست؛ شناسه ملی را وارد کنید.'];
        }

        if ($nature === 'natural' && filled($values['national_id'] ?? null)) {
            $errors['national_id'] = ['برای شخص حقیقی، شناسه ملی معتبر نیست؛ کد ملی را وارد کنید.'];
        }

        return $errors;
    }

    private function cellValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        return collect($row)->every(fn ($value) => blank($value));
    }

    /**
     * @param  Collection<int, object>  $models
     * @return array<string, int>
     */
    private function nameMap($models): array
    {
        $map = [];

        foreach ($models as $model) {
            $map[$this->normalizeHeader($model->name)] = $model->id;
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $map
     * @return array{ids: array<int, int>, missing: array<int, string>}
     */
    private function resolveNames(?string $value, array $map): array
    {
        if (blank($value)) {
            return ['ids' => [], 'missing' => []];
        }

        $names = preg_split('/[,،]/u', $value) ?: [];
        $ids = [];
        $missing = [];

        foreach ($names as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            $id = $map[$this->normalizeHeader($name)] ?? null;

            if ($id === null) {
                $missing[] = $name;
            } else {
                $ids[] = $id;
            }
        }

        return ['ids' => array_values(array_unique($ids)), 'missing' => $missing];
    }

    private function firstSheet(string $filePath): Worksheet
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);

        return $reader->load($filePath)->getSheet(0);
    }
}
