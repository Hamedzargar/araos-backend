<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesMeetingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead', fn () => $this->lead ? [
                'id' => $this->lead->id,
                'full_name' => $this->lead->contactName(),
                'organization_name' => $this->lead->customer?->legal_name,
                'pre_invoice_code' => $this->lead->pre_invoice_code,
            ] : null),
            'expert' => $this->whenLoaded('expert', fn () => $this->expert ? [
                'id' => $this->expert->id,
                'full_name' => trim($this->expert->first_name.' '.$this->expert->last_name),
            ] : null),
            'route' => $this->route?->value,
            'date' => $this->date,
            'time' => $this->time,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'completion_percent' => $this->completion_percent,
            'result' => $this->result,
            'no_show_reason' => $this->no_show_reason,
            'notes' => $this->notes,
        ];
    }
}
