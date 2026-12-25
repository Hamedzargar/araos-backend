<?php

namespace App\Http\Resources;

use App\Support\ExchangeRate;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationBundleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            // sady: قیمت فروشگاه برای نمایش در لیست عملیات محصولات
            'bundle_price' => [
                'dollar' => $this->bundle_price_dollar !== null ? (float) $this->bundle_price_dollar : null,
                'rial' => ExchangeRate::dollarToRialValue($this->bundle_price_dollar),
            ],
            'status' => $this->operationStatus(),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
