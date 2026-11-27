<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CouponLedgerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'date' => JalaliDate::toJalaliDate($this->created_at),
            'order' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'pre_invoice_code' => $this->invoice->pre_invoice_code,
                'number' => (string) $this->invoice->id,
                'items' => $this->invoice->items->map(fn ($item) => [
                    'id' => $item->id,
                    'bundle_id' => $item->bundle_id,
                    'bundle' => $item->bundle ? [
                        'id' => $item->bundle->id,
                        'name' => $item->bundle->name,
                        'description' => $item->bundle->sale_description ?? $item->bundle->short_description,
                        'featured_image' => $item->bundle->getFirstMediaUrl('featured_image') ?: null,
                    ] : null,
                    'quantity' => (float) $item->quantity,
                    'line_total' => (float) $item->line_total,
                ]),
            ] : null),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
            ] : null),
            'order_amount' => $this->whenLoaded('invoice', fn () => (float) ($this->invoice?->total ?? 0)),
            'discount_amount' => (float) $this->amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'budget' => $this->whenLoaded('budget', fn () => $this->budget ? [
                'id' => $this->budget->id,
                'year' => (int) $this->budget->year,
                'quarter' => $this->budget->quarter?->value,
                'quarter_label' => $this->budget->quarter?->label(),
            ] : null),
            'used_at' => JalaliDate::toJalaliDateTime($this->used_at),
            'returned_at' => JalaliDate::toJalaliDateTime($this->returned_at),
        ];
    }
}
