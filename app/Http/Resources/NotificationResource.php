<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'data' => $this->data,
            'read_at' => JalaliDate::toJalaliDateTime($this->read_at),
            'seen_at' => JalaliDate::toJalaliDateTime($this->seen_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
