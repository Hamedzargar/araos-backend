<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DesignFinalBriefResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'snapshots' => $this->snapshots,
            'notes' => $this->notes,
            'approved' => $this->approved_at !== null,
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
            'files' => $this->getMedia('design')->map(fn ($media) => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
                'file_name' => $media->file_name,
            ]),
        ];
    }
}
