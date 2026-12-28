<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\LeadOptions;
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
            'industry' => $this->industry,
            'industry_label' => LeadOptions::label('industry', $this->industry),
            'other_industry' => $this->other_industry,
            'other_industry_label' => LeadOptions::label('industry', $this->other_industry),
            'other_values' => $this->other_values ?? [],
            'economic_code' => $this->economic_code,
            'number_of_employees' => $this->number_of_employees,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'addresses' => CustomerAddressResource::collection($this->whenLoaded('addresses')),
            'relations' => CustomerUserResource::collection($this->whenLoaded('customerUsers')),
            'wallet' => $this->whenLoaded('wallet', fn () => [
                'balance' => (float) ($this->wallet?->balance ?? 0),
            ]),
            'crm_assigned_units' => $this->whenLoaded('unitCrmSpecialists', fn () => $this->unitCrmSpecialists
                ->map(fn ($binding) => [
                    'organization_unit' => $binding->organization_unit,
                    'organization_unit_label' => LeadOptions::label('organizational_unit', $binding->organization_unit),
                ])
                ->values()),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
