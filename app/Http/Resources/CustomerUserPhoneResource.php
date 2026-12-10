<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerUserPhoneResource extends JsonResource
{
    public static function labelFor(?string $type): ?string
    {
        return match ($type) {
            'phone' => 'همراه',
            'fixed' => 'ثابت',
            default => null,
        };
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => self::labelFor($this->type),
            'number' => $this->number,
            'extension' => $this->extension,
            'is_default' => $this->is_default,
        ];
    }
}
