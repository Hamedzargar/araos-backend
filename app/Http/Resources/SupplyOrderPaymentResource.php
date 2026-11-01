<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => (float) $this->amount,
            'method' => $this->method,
            'paid_at' => JalaliDate::toJalaliDateTime($this->paid_at),
            'reference' => $this->reference,
            'bank_snapshot' => $this->bank_snapshot,
            'notes' => $this->notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
