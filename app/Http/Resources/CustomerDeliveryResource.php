<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->invoice_id,
            'receiver_name' => $this->receiver_name,
            'quantity' => (int) $this->quantity,
            'delivered_at' => JalaliDate::toJalaliDateTime($this->delivered_at),
            'notes' => $this->notes,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
