<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponBudgetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $reserved = (float) ($this->reserved_amount ?? $this->unusedCoupons()->sum('amount'));
        $consumed = (float) ($this->consumed_amount ?? $this->usedCoupons()->sum('amount'));
        $returned = (float) ($this->returned_amount ?? $this->returnedCoupons()->sum('amount'));

        return [
            'id' => $this->id,
            'year' => (int) $this->year,
            'quarter' => $this->quarter?->value,
            'quarter_label' => $this->quarter?->label(),
            'amount' => (float) $this->amount,
            'reserved_amount' => $reserved,
            'consumed_amount' => $consumed,
            'returned_amount' => $returned,
            'available_amount' => max(0, (float) $this->amount - $reserved - $consumed),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'notes' => $this->notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
