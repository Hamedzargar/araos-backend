<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InquiryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'product' => new ProductResource($this->whenLoaded('product')),
            'is_manual' => $this->is_manual,
            'request_code' => $this->request_code,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at,
            'currency' => $this->currency,
            'requested_by' => $this->whenLoaded('requestedBy'),
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at,
            'inquiry_suppliers' => InquirySupplierResource::collection($this->whenLoaded('inquirySuppliers')),
            'checklist' => $this->whenLoaded('inquirySuppliers', fn () => $this->checklist()),
            'lead_times' => LeadTimeResource::collection($this->whenLoaded('leadTimes')),
            'created_at' => $this->created_at,
        ];
    }
}
