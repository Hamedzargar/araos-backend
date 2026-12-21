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
            'assigned_admin' => $this->whenLoaded('assignedAdmin', function () {
                $admin = $this->assignedAdmin;

                return $admin ? [
                    'id' => $admin->id,
                    'full_name' => $admin->first_name.' '.$admin->last_name,
                ] : null;
            }),
        ];
    }
}
