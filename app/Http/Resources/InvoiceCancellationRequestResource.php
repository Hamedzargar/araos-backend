<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceCancellationRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'cancellation_notes' => $this->cancellation_notes,
            'cancellation_penalty' => $this->cancellation_penalty !== null ? (float) $this->cancellation_penalty : null,
            'requested_by' => $this->requested_by,
            'requester' => $this->whenLoaded('requester', fn () => $this->requester ? [
                'id' => $this->requester->id,
                'full_name' => trim($this->requester->first_name.' '.$this->requester->last_name),
            ] : null),
            'decided_by' => $this->decided_by,
            'decider' => $this->whenLoaded('decider', fn () => $this->decider ? [
                'id' => $this->decider->id,
                'full_name' => trim($this->decider->first_name.' '.$this->decider->last_name),
            ] : null),
            'decided_at' => JalaliDate::toJalaliDateTime($this->decided_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
