<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerAddressResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'address_name' => $this->address_name,
            'state_id' => $this->state_id,
            'state' => new StateResource($this->whenLoaded('state')),
            'city_id' => $this->city_id,
            'city' => new CityResource($this->whenLoaded('city')),
            'address_detail' => $this->address_detail,
            'postal_code' => $this->postal_code,
            'phone_number' => $this->phone_number,
            'is_default' => $this->is_default,
        ];
    }
}
