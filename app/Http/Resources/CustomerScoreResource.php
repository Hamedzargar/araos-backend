<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerScoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_id' => $this->id,
            'invoice_number' => 'INV-'.$this->id,
            'order_title' => $this->orderName(),
            'order_subtitle' => $this->orderSubtitle(),
            'amount' => (float) $this->total,
            'quantity' => (float) $this->items->sum('quantity'),
            'date' => JalaliDate::toJalaliDate($this->created_at),
            'score' => $this->qualification_average !== null
                ? (float) $this->qualification_average
                : null,
            'notes' => $this->notes,
        ];
    }
}
