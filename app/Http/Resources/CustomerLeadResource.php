<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerLeadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_code' => 'LID-'.$this->id,
            'progress' => $this->completionPercent(),
            'status' => $this->stage?->value,
            'status_label' => $this->stage?->label(),
            'expert' => $this->admin
                ? trim($this->admin->first_name.' '.$this->admin->last_name)
                : null,
            'input_source' => $this->inputSource?->name,
            'status_tone' => $this->statusTone(),
            'input_source_tone' => $this->inputSourceTone(),
        ];
    }

    private function statusTone(): string
    {
        return match ($this->stage?->value) {
            'lead', 'base_pool', 'assigned_to_admin' => 'slate',
            'reached_to_sale', 'sale_assigned' => 'blue',
            'sale_manager' => 'purple',
            'pre_invoice' => 'amber',
            'invoiced' => 'green',
            'cold_pool', 'death_pool', 'cancelled' => 'red',
            default => 'slate',
        };
    }

    private function inputSourceTone(): string
    {
        $palette = ['blue', 'green', 'amber', 'purple', 'pink', 'teal'];

        return $palette[((int) ($this->input_source_id ?? 0)) % count($palette)];
    }
}
