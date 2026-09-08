<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquirySupplierResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'inquiry_id' => $this->inquiry_id,
            'supplier_id' => $this->supplier_id,
            'supplier' => new SupplierResource($this->whenLoaded('supplier')),
            'status' => $this->status->value,
            'price' => $this->price,
            'currency' => $this->currency,
            'lead_time_days' => $this->lead_time_days,
            'submitted_at' => $this->submitted_at,
            'notes' => $this->notes,
            'lead_times' => LeadTimeResource::collection($this->whenLoaded('leadTimes')),
        ];
    }
}
