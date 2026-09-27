<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight supplier lookup used when assigning suppliers to an inquiry.
 * Only approved + active suppliers are returned.
 */
class SupplierBankResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'rating' => $this->rating(),
            'specialist' => $this->whenLoaded('marketer', function () {
                $marketer = $this->marketer;

                return $marketer ? [
                    'id' => $marketer->id,
                    'full_name' => $marketer->first_name.' '.$marketer->last_name,
                ] : null;
            }),
        ];
    }
}
