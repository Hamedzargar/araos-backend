<?php

namespace App\Models;

use App\Casts\JalaliDateTime;
use App\Enums\ProductionUnitStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['production_batch_id', 'assemble_barcode', 'status', 'assembled_at', 'assembled_by', 'qc_passed_at', 'qc_passed_by', 'scrap_reason'])]
class ProductionUnit extends Model
{
    protected $casts = [
        'status' => ProductionUnitStatus::class,
        'assembled_at' => JalaliDateTime::class,
        'qc_passed_at' => JalaliDateTime::class,
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductionBatch::class, 'production_batch_id');
    }

    public function qcPassedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'qc_passed_by');
    }

    public function assembledBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assembled_by');
    }
}
