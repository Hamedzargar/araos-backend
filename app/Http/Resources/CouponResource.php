<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'amount' => (float) $this->amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'budget' => $this->whenLoaded('budget', fn () => $this->budget ? [
                'id' => $this->budget->id,
                'year' => (int) $this->budget->year,
                'quarter' => $this->budget->quarter?->value,
                'quarter_label' => $this->budget->quarter?->label(),
                'status' => $this->budget->status?->value,
                'status_label' => $this->budget->status?->label(),
            ] : null),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'pre_invoice_code' => $this->invoice->pre_invoice_code,
                'number' => (string) $this->invoice->id,
                'total' => (float) $this->invoice->total,
            ] : null),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
            ] : null),
            'used_at' => JalaliDate::toJalaliDateTime($this->used_at),
            'returned_at' => JalaliDate::toJalaliDateTime($this->returned_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
