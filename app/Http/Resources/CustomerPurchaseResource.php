<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerPurchaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_number' => 'INV-'.$this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'amount' => (float) $this->total,
            'quantity' => (float) $this->items->sum('quantity'),
            'sales_expert' => $this->salesExpertName(),
            'date' => JalaliDate::toJalaliDate($this->created_at),
            'order_title' => $this->orderName(),
            'order_subtitle' => $this->orderSubtitle(),
        ];
    }
}
