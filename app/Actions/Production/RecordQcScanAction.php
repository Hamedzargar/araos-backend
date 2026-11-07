<?php

namespace App\Actions\Production;

use App\Enums\ProductionBatchStatus;
use App\Enums\ProductionUnitStatus;
use App\Models\ProductionBatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordQcScanAction
{
    public function execute(ProductionBatch $batch, string $barcode, ?int $adminId = null): array
    {
        return DB::transaction(function () use ($batch, $barcode, $adminId) {
            if ($batch->status === ProductionBatchStatus::Paused) {
                throw ValidationException::withMessages([
                    'barcode' => 'تولید متوقف است و اسکن QC امکان‌پذیر نیست.',
                ]);
            }

            $unit = $batch->units()
                ->where('assemble_barcode', $barcode)
                ->lockForUpdate()
                ->first();

            if (! $unit) {
                throw ValidationException::withMessages([
                    'barcode' => 'بارکد اسکن‌شده در این سفارش پیدا نشد.',
                ]);
            }

            if ($unit->status === ProductionUnitStatus::QcPassed) {
                (new SyncProductionBatchStatusAction)->execute($unit);

                return [
                    'unit' => $unit->fresh('qcPassedBy'),
                    'already_scanned' => true,
                ];
            }

            if ($unit->status !== ProductionUnitStatus::Assembled) {
                throw ValidationException::withMessages([
                    'barcode' => "بسته در وضعیت «{$unit->status?->label()}» است و قابل اسکن QC نیست.",
                ]);
            }

            $unit->update([
                'status' => ProductionUnitStatus::QcPassed->value,
                'qc_passed_at' => now(),
                'qc_passed_by' => $adminId,
            ]);

            (new SyncProductionBatchStatusAction)->execute($unit->fresh());

            return [
                'unit' => $unit->fresh('qcPassedBy'),
                'already_scanned' => false,
            ];
        });
    }
}
