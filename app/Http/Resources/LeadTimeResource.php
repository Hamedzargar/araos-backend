<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadTimeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inquiry_id' => $this->inquiry_id,
            'inquiry_supplier_id' => $this->inquiry_supplier_id,
            'supplier_id' => $this->supplier_id,
            'days' => $this->days,
            'note' => $this->note,
            'submitted_at' => $this->submitted_at,
        ];
    }
}
