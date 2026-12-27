<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationSettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'label' => $this->resource['label'],
            'type' => $this->resource['type'],
            'enabled' => $this->resource['enabled'],
            'roles' => $this->resource['roles'],
            'default_enabled' => $this->resource['default_enabled'],
            'default_roles' => $this->resource['default_roles'],
        ];
    }
}
