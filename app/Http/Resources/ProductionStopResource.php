<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionStopResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'scope' => $this->scope,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason_title ?: $this->reason?->title,
            'reason_id' => $this->reason_id,
            'reason_title' => $this->reason_title,
            'notes' => $this->notes,
            'started_at' => JalaliDate::toJalaliDateTime($this->started_at),
            'resumed_at' => JalaliDate::toJalaliDateTime($this->resumed_at),
            'stopped_by' => $this->whenLoaded('stopper', fn () => $this->stopper ? [
                'id' => $this->stopper->id,
                'name' => trim($this->stopper->first_name.' '.$this->stopper->last_name),
            ] : null),
            'resumed_by' => $this->whenLoaded('resumer', fn () => $this->resumer ? [
                'id' => $this->resumer->id,
                'name' => trim($this->resumer->first_name.' '.$this->resumer->last_name),
            ] : null),
            'referred_to' => $this->whenLoaded('referredTo', fn () => $this->referredTo ? [
                'id' => $this->referredTo->id,
                'name' => trim($this->referredTo->first_name.' '.$this->referredTo->last_name),
            ] : null),
            'affected_batches_count' => $this->whenCounted('batches'),
            'batches' => $this->whenLoaded('batches', fn () => $this->batches->map(fn ($batch) => [
                'id' => $batch->id,
                'production_number' => $batch->id,
                'bundle_name' => $batch->invoiceItem?->bundle?->name,
                'previous_status' => $batch->pivot->previous_status,
                'current_status' => $batch->status?->value,
                'current_status_label' => $batch->status?->label(),
                'resumed_at' => JalaliDate::toJalaliDateTime($batch->pivot->resumed_at),
            ])),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
