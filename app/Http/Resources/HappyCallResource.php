<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\LeadOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HappyCallResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'pre_invoice_code' => $this->invoice?->pre_invoice_code,
            'customer' => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
                'trade_name' => $this->customer->trade_name,
            ] : null,
            'organization_unit' => $this->organization_unit,
            'organization_unit_label' => LeadOptions::label('organizational_unit', $this->organization_unit),
            'crm_specialist' => $this->whenLoaded('crmSpecialist', fn () => $this->crmSpecialist ? [
                'id' => $this->crmSpecialist->id,
                'full_name' => trim($this->crmSpecialist->first_name.' '.$this->crmSpecialist->last_name),
            ] : null),
            'assigned_by' => $this->whenLoaded('assigner', fn () => $this->assigner ? [
                'id' => $this->assigner->id,
                'full_name' => trim($this->assigner->first_name.' '.$this->assigner->last_name),
            ] : null),
            'assigned_at' => JalaliDate::toJalaliDateTime($this->assigned_at),
            'delivered_at' => $this->whenLoaded('invoice', fn () => JalaliDate::toJalaliDateTime($this->invoice?->customerDelivery?->delivered_at)),
            'receiver_name' => $this->whenLoaded('invoice', fn () => $this->invoice?->customerDelivery?->receiver_name),
            'qualification_completed' => $this->whenLoaded('invoice', fn () => $this->invoice?->qualification_completed_at !== null),
            'qualification_completed_at' => $this->whenLoaded('invoice', fn () => JalaliDate::toJalaliDateTime($this->invoice?->qualification_completed_at)),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
