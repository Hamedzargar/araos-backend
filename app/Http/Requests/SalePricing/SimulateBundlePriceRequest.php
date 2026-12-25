<?php

namespace App\Http\Requests\SalePricing;

use App\Models\Bundle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimulateBundlePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $bundle = $this->route('bundle');
        $bundleId = $bundle instanceof Bundle ? $bundle->getKey() : null;

        return [
            'alternatives' => ['nullable', 'array'],
            'alternatives.*.bundle_bom_item_id' => [
                'required', 'integer',
                Rule::exists('bundle_bom_items', 'id')->where('bundle_id', $bundleId),
            ],
            'alternatives.*.product_id' => ['required', 'integer', 'exists:products,id'],

            'custom_design' => ['nullable', 'array'],
            'custom_design.*.bundle_bom_item_id' => [
                'required', 'integer',
                Rule::exists('bundle_bom_items', 'id')->where('bundle_id', $bundleId),
            ],
            'custom_design.*.needed' => ['required', 'boolean'],

            'branding' => ['nullable', 'array'],
            'branding.*.bundle_branding_id' => [
                'required', 'integer',
                Rule::exists('bundle_brandings', 'id')->where('bundle_id', $bundleId),
            ],
            'branding.*.needed' => ['required', 'boolean'],
        ];
    }
}
