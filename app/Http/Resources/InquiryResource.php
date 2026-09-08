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
            'bundle_id' => $this->bundle_id,
            'bundle' => new BundleResource($this->whenLoaded('bundle')),
            'is_manual' => $this->is_manual,
            'status' => $this->status->value,
            'expires_at' => $this->expires_at,
            'currency' => $this->currency,
            'requested_by' => $this->whenLoaded('requestedBy'),
            'notes' => $this->notes,
            'submitted_at' => $this->submitted_at,
            'inquiry_suppliers' => InquirySupplierResource::collection($this->whenLoaded('inquirySuppliers')),
            'lead_times' => LeadTimeResource::collection($this->whenLoaded('leadTimes')),
            'created_at' => $this->created_at,
        ];
    }
}
