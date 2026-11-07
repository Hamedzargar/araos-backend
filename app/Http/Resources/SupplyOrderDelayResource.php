<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderDelayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reason_id' => $this->reason_id,
            'reason_title' => $this->reason_title,
            'description' => $this->description,
            'announced_date' => JalaliDate::toJalaliDate($this->announced_date),
            'system_date' => JalaliDate::toJalaliDate($this->system_date),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
