<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderDeliveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'delivered_date' => JalaliDate::toJalaliDate($this->delivered_date),
            'deliverer_name' => $this->deliverer_name,
            'description' => $this->description,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
