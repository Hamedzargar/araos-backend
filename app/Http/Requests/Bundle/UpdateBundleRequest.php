<?php

namespace App\Http\Requests\Bundle;

use App\Http\Requests\Bundle\Concerns\ValidatesBundleProducts;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBundleRequest extends FormRequest
{
    use ValidatesBundleProducts;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('bundles', 'slug')->ignore($this->route('bundle'))],
            'bundle_type' => ['sometimes', Rule::in(['odm', 'oem'])],
            'short_description' => ['nullable', 'string'],
            'long_description' => ['nullable', 'string'],
            'site_description' => ['nullable', 'string'],
            'sale_description' => ['nullable', 'string'],
            'brief_description' => ['nullable', 'string'],
            'moq' => ['nullable', 'array'],
            'moq.level_one' => ['nullable', 'integer', 'min:0'],
            'moq.level_two' => ['nullable', 'integer', 'min:0'],
            'moq.level_three' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_archived' => ['nullable', 'boolean'],
            'minimum_order_quantity' => ['nullable', 'integer', 'min:1'],
            'unit_packing_time_min' => ['nullable', 'integer', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'bundle_category_id' => ['nullable', 'integer', 'exists:bundle_categories,id'],
            'bundle_tag_ids' => ['nullable', 'array'],
            'bundle_tag_ids.*' => ['integer', 'exists:bundle_tags,id'],
            'bundle_badge_ids' => ['nullable', 'array'],
            'bundle_badge_ids.*' => ['integer', 'exists:bundle_badges,id'],
            'extra_fee_ids' => ['nullable', 'array'],
            'extra_fee_ids.*' => ['integer', 'exists:extra_fees,id'],
            'featured_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'gallery_media_ids' => ['nullable', 'array'],
            'gallery_media_ids.*' => ['integer', 'exists:media,id'],
            'brief_gallery_media_ids' => ['nullable', 'array'],
            'brief_gallery_media_ids.*' => ['integer', 'exists:media,id'],
            'bom' => ['nullable', 'array'],
            'bom.*.product_id' => ['required', 'integer', $this->productVariationRule()],
            'bom.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'bom.*.check_mode' => ['nullable', Rule::in(['normal', 'mandatory'])],
            'bom.*.is_changeable' => ['nullable', 'boolean'],
            'bom.*.change_type' => ['nullable', Rule::in(['alternative', 'custom_design'])],
            'bom.*.alternatives' => ['nullable', 'array'],
            'bom.*.alternatives.*.product_id' => ['required', 'integer', $this->productVariationRule()],
            'bom.*.alternatives.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'bom.*.children' => ['nullable', 'array'],
            'bom.*.children.*.product_id' => ['required', 'integer', $this->productVariationRule()],
            'bom.*.children.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'bom.*.children.*.check_mode' => ['nullable', Rule::in(['normal', 'mandatory'])],
            'bom.*.children.*.is_changeable' => ['nullable', 'boolean'],
            'bom.*.children.*.change_type' => ['nullable', Rule::in(['alternative', 'custom_design'])],
            'bom.*.children.*.alternatives' => ['nullable', 'array'],
            'bom.*.children.*.children' => ['nullable', 'array'],
            'brandings' => ['nullable', 'array'],
            'brandings.*.product_id' => ['required', 'integer', $this->productVariationRule()],
            'brandings.*.width' => ['nullable', 'numeric', 'min:0'],
            'brandings.*.height' => ['nullable', 'numeric', 'min:0'],
            'brandings.*.mockup_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'brandings.*.description' => ['nullable', 'string'],
        ];
    }
}
