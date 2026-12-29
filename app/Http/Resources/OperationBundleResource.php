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
        $leadTimes = $this->chosenLeadTimes();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'bundle_sepidar_code' => $this->bundle_sepidar_code,
            'bundle_type' => $this->bundle_type?->value,
            'bundle_type_label' => $this->bundle_type?->label(),
            'bundle_category' => new BundleCategoryResource($this->whenLoaded('bundleCategory')),
            // sady: قیمت محاسبه‌شده نهایی باندل (ریال و دلار)
            'bundle_price' => [
                'dollar' => $this->bundle_price_dollar !== null ? (float) $this->bundle_price_dollar : null,
                'rial' => ExchangeRate::dollarToRialValue($this->bundle_price_dollar),
            ],
            // sady: وضعیت عملیات محصول برای ستون وضعیت در لیست
            'status' => $this->operationStatus(),
            'lead_time_normal' => $leadTimes['normal'],
            'lead_time_vip' => $leadTimes['vip'],
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }
}
