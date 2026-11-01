<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'document_amount' => $this->document_amount !== null ? (float) $this->document_amount : null,
            'requested_amount' => $this->requested_amount !== null ? (float) $this->requested_amount : null,
            'bank_snapshot' => $this->bank_snapshot,
            'invoice_media' => $this->whenLoaded('invoiceMedia', fn () => $this->invoiceMedia ? [
                'id' => $this->invoiceMedia->getKey(),
                'url' => $this->invoiceMedia->getUrl(),
                'file_name' => $this->invoiceMedia->file_name,
            ] : null),
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'notes' => $this->notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
