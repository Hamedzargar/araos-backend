<?php

namespace App\Actions\Crm;

use App\Enums\InteractionType;
use App\Enums\LeadType;
use App\Enums\OrganizationalUnit;
use App\Http\Requests\Lead\StoreLeadRequest;
use App\Models\InputSource;
use App\Models\Lead;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bulk-import marketing leads from an .xlsx sheet.
 *
 * Leads follow the normal add-lead path (including second-lead detection), so
 * they are **not** bypassing evaluation. Duplicates are skipped and rows are
 * processed independently, so a bad row never aborts the rest of the file.
 */
class ImportLeadsAction
{
    /**
     * Canonical column key => accepted header aliases (English keys + Persian labels).
     *
     * @var array<string, array<int, string>>
     */
    public const COLUMNS = [
        'trade_name' => ['trade_name', 'نام تجاری', 'نام برند', 'نام سازمان'],
        'organizational_unit' => ['organizational_unit', 'واحد سازمانی', 'واحد'],
        'full_name' => ['full_name', 'نام و نام خانوادگی رابط', 'نام رابط', 'نام و نام خانوادگی'],
        'phone' => ['phone', 'شماره تماس رابط', 'شماره تماس', 'تلفن رابط'],
        'lead_type' => ['lead_type', 'نوع لید'],
        'interaction_type' => ['interaction_type', 'نوع تعامل'],
        'input_source' => ['input_source', 'کانال ورودی', 'منبع ورودی', 'کانال'],
        'note' => ['note', 'یادداشت', 'توضیحات'],
        'referrer_name' => ['referrer_name', 'معرف', 'نام معرف'],
        'referrer_phone' => ['referrer_phone', 'شماره تماس معرف', 'تلفن معرف'],
        'other_channel_name' => ['other_channel_name', 'نام کانال دیگر', 'کانال دیگر'],
    ];

    /**
     * @return array{total_rows: int, created: int, skipped: int, failed: int, rows: array<int, array<string, mixed>>}
     */
    public function execute(string $filePath): array
    {
        $sheet = $this->firstSheet($filePath);
        $rows = $sheet->toArray(null, true, false, false);

        [$headerIndex, $columnMap] = $this->resolveHeaders($rows);

        $units = $this->enumMap(OrganizationalUnit::class);
        $leadTypes = $this->enumMap(LeadType::class);
        $interactionTypes = $this->enumMap(InteractionType::class);
        $inputSources = $this->inputSourceMap();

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

            $result = $this->importRow($row, $columnMap, $units, $leadTypes, $interactionTypes, $inputSources);

            $summary['rows'][] = ['row' => $index + 1] + $result;
            $summary[$result['status']]++;
        }

        return $summary;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<int, string>  $columnMap
     * @param  array<string, string>  $units
     * @param  array<string, string>  $leadTypes
     * @param  array<string, string>  $interactionTypes
     * @param  array<string, int>  $inputSources
     * @return array<string, mixed>
     */
    private function importRow(array $row, array $columnMap, array $units, array $leadTypes, array $interactionTypes, array $inputSources): array
    {
        $values = [];

        foreach ($columnMap as $columnIndex => $key) {
            $values[$key] = $this->cellValue($row[$columnIndex] ?? null);
        }

        $errors = [];

        $unit = $this->resolveEnum($values['organizational_unit'] ?? null, $units);
        if ($unit === null && filled($values['organizational_unit'] ?? null)) {
            $errors['organizational_unit'] = ['واحد سازمانی نامعتبر است.'];
        }

        $leadType = $this->resolveEnum($values['lead_type'] ?? null, $leadTypes);
        if ($leadType === null && filled($values['lead_type'] ?? null)) {
            $errors['lead_type'] = ['نوع لید نامعتبر است.'];
        }

        $interactionType = $this->resolveEnum($values['interaction_type'] ?? null, $interactionTypes);
        if ($interactionType === null && filled($values['interaction_type'] ?? null)) {
            $errors['interaction_type'] = ['نوع تعامل نامعتبر است.'];
        }

        $inputSourceId = $this->resolveInputSource($values['input_source'] ?? null, $inputSources);
        if ($inputSourceId === null && filled($values['input_source'] ?? null)) {
            $errors['input_source'] = ['کانال ورودی نامعتبر است.'];
        }

        $payload = [
            'trade_name' => $values['trade_name'] ?? null,
            'organizational_unit' => $unit,
            'full_name' => $values['full_name'] ?? null,
            'phone' => $values['phone'] ?? null,
            'lead_type' => $leadType,
            'interaction_type' => $interactionType,
            'input_source_id' => $inputSourceId,
            'note' => $values['note'] ?? null,
            'referrer_name' => $values['referrer_name'] ?? null,
            'referrer_phone' => $values['referrer_phone'] ?? null,
            'other_channel_name' => $values['other_channel_name'] ?? null,
        ];

        $formRequest = new StoreLeadRequest;
        $formRequest->merge($payload);
        $validator = Validator::make($payload, $formRequest->rules());

        if ($validator->fails()) {
            return [
                'status' => 'failed',
                'trade_name' => $payload['trade_name'],
                'errors' => $errors + $validator->errors()->toArray(),
            ];
        }

        if ($errors !== []) {
            return [
                'status' => 'failed',
                'trade_name' => $payload['trade_name'],
                'errors' => $errors,
            ];
        }

        if ($this->isDuplicate($payload)) {
            return [
                'status' => 'skipped',
                'reason' => 'duplicate',
                'trade_name' => $payload['trade_name'],
            ];
        }

        try {
            $lead = (new CreateLeadAction)->execute($payload);
        } catch (\Throwable $e) {
            return [
                'status' => 'failed',
                'trade_name' => $payload['trade_name'],
                'errors' => ['row' => [$e->getMessage()]],
            ];
        }

        return [
            'status' => 'created',
            'lead_id' => $lead->id,
            'trade_name' => $payload['trade_name'],
            'is_second_lead' => (bool) $lead->is_second_lead,
        ];
    }

    /**
     * Duplicate = same trade_name + organizational_unit + contact full name.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isDuplicate(array $payload): bool
    {
        $tradeName = trim((string) ($payload['trade_name'] ?? ''));
        $unit = $payload['organizational_unit'] ?? null;
        $fullName = trim((string) ($payload['full_name'] ?? ''));

        if ($tradeName === '' || $unit === null || $fullName === '') {
            return false;
        }

        [$first, $last] = $this->splitName($fullName);

        return Lead::query()
            ->whereHas('customer', fn ($query) => $query->where('trade_name', $tradeName))
            ->whereHas('customerUser', fn ($query) => $query->where('organizational_unit', $unit))
            ->whereHas('customerUser.user', fn ($query) => $query
                ->where('first_name', $first)
                ->where('last_name', $last))
            ->exists();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [$parts[0] ?? $name, $parts[1] ?? ''];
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
                $key = $lookup[$this->normalizeKey($cell)] ?? null;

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
                $lookup[$this->normalizeKey($alias)] = $key;
            }
        }

        return $lookup;
    }

    /**
     * @param  class-string  $enumClass
     * @return array<string, string>
     */
    private function enumMap(string $enumClass): array
    {
        $map = [];

        foreach ($enumClass::cases() as $case) {
            $map[$this->normalizeKey($case->value)] = $case->value;

            if (method_exists($case, 'label')) {
                $map[$this->normalizeKey($case->label())] = $case->value;
            }
        }

        return $map;
    }

    /**
     * @return array<string, int>
     */
    private function inputSourceMap(): array
    {
        $map = [];

        foreach (InputSource::query()->get(['id', 'name']) as $source) {
            $map[$this->normalizeKey($source->name)] = $source->id;
            $map[(string) $source->id] = $source->id;
        }

        return $map;
    }

    /**
     * @param  array<string, string>  $map
     */
    private function resolveEnum(?string $value, array $map): ?string
    {
        if (blank($value)) {
            return null;
        }

        return $map[$this->normalizeKey($value)] ?? null;
    }

    /**
     * @param  array<string, int>  $map
     */
    private function resolveInputSource(?string $value, array $map): ?int
    {
        if (blank($value)) {
            return null;
        }

        return $map[$this->normalizeKey($value)] ?? null;
    }

    private function normalizeKey(mixed $value): string
    {
        return Str::lower(trim((string) $value));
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

    private function firstSheet(string $filePath): Worksheet
    {
        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);

        return $reader->load($filePath)->getSheet(0);
    }
}
