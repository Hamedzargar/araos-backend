<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierCreditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'source_supply_order_id' => $this->source_supply_order_id,
            'amount' => (float) $this->amount,
            'remaining_amount' => (float) $this->remaining_amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'notes' => $this->notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
