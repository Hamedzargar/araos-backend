<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\LeadOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerUnitCrmSpecialistResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'organization_unit' => $this->organization_unit,
            'organization_unit_label' => LeadOptions::label('organizational_unit', $this->organization_unit),
            'admin_id' => $this->admin_id,
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? [
                'id' => $this->admin->id,
                'full_name' => trim($this->admin->first_name.' '.$this->admin->last_name),
            ] : null),
            'assigned_by' => $this->whenLoaded('assigner', fn () => $this->assigner ? [
                'id' => $this->assigner->id,
                'full_name' => trim($this->assigner->first_name.' '.$this->assigner->last_name),
            ] : null),
            'assigned_at' => JalaliDate::toJalaliDateTime($this->assigned_at),
        ];
    }
}
