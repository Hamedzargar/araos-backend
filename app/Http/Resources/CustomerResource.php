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
            'trade_name' => $this->trade_name,
            'organization_type' => $this->organization_type,
            'website' => $this->website,
            'national_id' => $this->national_id,
            'sepidar_code' => $this->sepidar_code,
            'industry' => $this->industry?->value,
            'industry_label' => $this->industry?->label(),
            'other_industry' => $this->other_industry?->value,
            'other_industry_label' => $this->other_industry?->label(),
            'organization_size' => $this->organization_size?->value,
            'organization_size_label' => $this->organization_size?->label(),
            'economic_code' => $this->economic_code,
            'number_of_employees' => $this->number_of_employees,
            'email' => $this->email,
            'is_active' => $this->is_active,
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
