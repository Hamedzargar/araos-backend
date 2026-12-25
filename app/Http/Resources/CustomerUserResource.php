<?php

namespace App\Http\Resources;

use App\Support\LeadOptions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->user;

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'full_name' => $user ? trim($user->first_name.' '.$user->last_name) : null,
            'phone' => $user?->phone_number,
            'email' => $user?->email,
            'organizational_unit' => $this->organizational_unit,
            'organizational_unit_label' => LeadOptions::label('organizational_unit', $this->organizational_unit),
            'organizational_position' => $this->organizational_position,
            'organizational_position_label' => LeadOptions::label('organizational_position', $this->organizational_position),
            'is_default' => $this->is_default,
            'relationship_description' => $this->relationship_description,
            'phones' => CustomerUserPhoneResource::collection($this->whenLoaded('phones')),
        ];
    }
}
