<?php

namespace App\Http\Resources;

use App\Support\CustomerProfileStats;
use Illuminate\Http\Request;

class CustomerProfileResource extends CustomerResource
{
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'profile_stats' => CustomerProfileStats::for($this->resource),
        ]);
    }
}
