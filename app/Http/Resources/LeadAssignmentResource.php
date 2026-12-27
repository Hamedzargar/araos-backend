<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LeadAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'lead_id' => $this->lead_id,
            'customer_id' => $this->customer_id,
            'organization_unit' => $this->organization_unit,
            'admin_id' => $this->admin_id,
            'admin' => $this->whenLoaded('admin', fn () => $this->admin ? [
                'id' => $this->admin->id,
                'full_name' => trim($this->admin->first_name.' '.$this->admin->last_name),
            ] : null),
            'role' => $this->role,
            'stage' => $this->stage,
            'assigned_at' => JalaliDate::toJalaliDateTime($this->assigned_at),
            'released_at' => JalaliDate::toJalaliDateTime($this->released_at),
            'released_reason' => $this->released_reason,
            // sady: مهلت SLA برای شمارش معکوس در فرانت‌اند
            'deadline' => $this->deadline?->toIso8601String(),
            'deadline_jalali' => JalaliDate::toJalaliDateTime($this->deadline),
            'sla_minutes' => $this->sla_minutes,
        ];
    }
}
