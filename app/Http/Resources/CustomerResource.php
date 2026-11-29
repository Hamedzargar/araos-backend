<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'legal_name' => $this->legal_name,
            'organization_work_area' => $this->organization_work_area,
            'organization_type' => $this->organization_type,
            'website' => $this->website,
            'national_id' => $this->national_id,
            'sepidar_code' => $this->sepidar_code,
            'trade_name' => $this->trade_name,
            'industry' => $this->industry?->value,
            'industry_label' => $this->industry?->label(),
            'economic_code' => $this->economic_code,
            'number_of_employees' => $this->number_of_employees,
            'is_verified' => $this->is_verified,
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'addresses' => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'relations' => CustomerUserResource::collection($this->whenLoaded('customerUsers')),
            'wallet' => $this->whenLoaded('wallet', fn () => [
                'balance' => (float) ($this->wallet?->balance ?? 0),
            ]),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
