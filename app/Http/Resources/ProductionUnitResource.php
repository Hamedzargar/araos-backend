<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionUnitResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'production_batch_id' => $this->production_batch_id,
            'assemble_barcode' => $this->assemble_barcode,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'assembled_at' => JalaliDate::toJalaliDateTime($this->assembled_at),
            'scrap_reason' => $this->scrap_reason,
        ];
    }
}
