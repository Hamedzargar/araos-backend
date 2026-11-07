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
            'assembled_by_id' => $this->assembled_by,
            'assembled_by' => $this->whenLoaded('assembledBy', fn () => $this->assembledBy ? [
                'id' => $this->assembledBy->id,
                'name' => trim($this->assembledBy->first_name.' '.$this->assembledBy->last_name),
            ] : null),
            'qc_passed_at' => JalaliDate::toJalaliDateTime($this->qc_passed_at),
            'qc_passed_by_id' => $this->qc_passed_by,
            'qc_passed_by' => $this->whenLoaded('qcPassedBy', fn () => $this->qcPassedBy ? [
                'id' => $this->qcPassedBy->id,
                'name' => trim($this->qcPassedBy->first_name.' '.$this->qcPassedBy->last_name),
            ] : null),
            'scrap_reason' => $this->scrap_reason,
        ];
    }
}
