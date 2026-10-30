<?php

namespace App\Http\Requests\Product;

use App\Rules\JalaliDateTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_type' => ['sometimes', Rule::in(['general', 'printed', 'branding'])],
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:255'],
            'short_description' => ['nullable', 'string'],
            'long_description' => ['nullable', 'string'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'parent_id' => ['nullable', 'integer', 'exists:products,id'],
            'color_id' => ['nullable', 'integer', 'exists:colors,id'],
            'is_variation' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'is_customizable' => ['nullable', 'boolean'],
            'metadata' => ['nullable', 'array'],
            'expiration_date' => ['nullable', new JalaliDateTime],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'unit_of_measure_id' => ['nullable', 'integer', 'exists:unit_of_measures,id'],
            'material' => ['nullable', 'string'],
            'material_uom_id' => ['nullable', 'integer', 'exists:unit_of_measures,id'],
            'has_fixed_size' => ['nullable', 'boolean'],
            'size_type' => ['nullable', Rule::in(['boxed', 'unboxed'])],
            'box_length' => ['nullable', 'numeric', 'min:0'],
            'box_width' => ['nullable', 'numeric', 'min:0'],
            'box_height' => ['nullable', 'numeric', 'min:0'],
            'storage_info' => ['nullable', 'string'],
            'has_expiration' => ['nullable', 'boolean'],
            'needs_serial' => ['nullable', 'boolean'],
            'featured_media_id' => ['nullable', 'integer', 'exists:media,id'],
            'gallery_media_ids' => ['nullable', 'array'],
            'gallery_media_ids.*' => ['integer', 'exists:media,id'],
            'product_files' => ['nullable', 'array'],
            'product_files.*.media_id' => ['required', 'integer', 'exists:media,id'],
            'product_files.*.title' => ['nullable', 'string'],
            'product_files.*.reupload_on_replacement' => ['nullable', 'boolean'],
        ];
    }
}
