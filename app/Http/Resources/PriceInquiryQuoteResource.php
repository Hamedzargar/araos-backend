<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PriceInquiryQuoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'assigned_admin' => $this->supplier->assignedAdmin ? [
                    'id' => $this->supplier->assignedAdmin->id,
                    'full_name' => $this->supplier->assignedAdmin->first_name.' '.$this->supplier->assignedAdmin->last_name,
                ] : null,
            ] : null),
            'price' => $this->price !== null ? (float) $this->price : null,
            'lead_time_days' => $this->lead_time_days,
            'description' => $this->description,
            'expires_at' => JalaliDate::toJalaliDateTime($this->expires_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
