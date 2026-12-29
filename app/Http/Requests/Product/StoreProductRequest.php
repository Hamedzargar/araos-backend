<?php

namespace App\Http\Requests\Product;

use App\Rules\JalaliDateTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'product_type' => ['nullable', Rule::in(['general', 'printed'])],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'product_sepidar_code' => ['nullable', 'string', 'max:255', Rule::unique('products', 'product_sepidar_code')],
            'short_description' => ['nullable', 'string'],
            'long_description' => ['nullable', 'string'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'length' => ['nullable', 'numeric', 'min:0'],
            'width' => ['nullable', 'numeric', 'min:0'],
            'height' => ['nullable', 'numeric', 'min:0'],
            'parent_id' => ['nullable', 'integer', 'exists:products,id'],
            'color_id' => ['nullable', 'integer', 'exists:colors,id'],
            'is_brandable' => ['nullable', 'boolean'],
            'variations' => ['required_without:parent_id', 'array', 'min:1'],
            'variations.*.id' => ['nullable', 'integer', 'exists:products,id'],
            'variations.*.name' => ['required', 'string', 'max:255'],
            'variations.*.color_id' => ['required', 'integer', 'exists:colors,id'],
            'metadata' => ['nullable', 'array'],
            'expiration_date' => [Rule::requiredIf(fn () => $this->boolean('has_expiration')), 'nullable', new JalaliDateTime],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'unit_of_measure_id' => ['nullable', 'integer', 'exists:unit_of_measures,id'],
            'warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where(fn ($query) => $query->where('is_depot', true))],
            'material' => ['nullable', 'string'],
            'has_fixed_size' => ['nullable', 'boolean'],
            'size_type' => ['nullable', Rule::in(['boxed', 'unboxed'])],
            'box_length' => ['nullable', 'numeric', 'min:0'],
            'box_width' => ['nullable', 'numeric', 'min:0'],
            'box_height' => ['nullable', 'numeric', 'min:0'],
            'storage_info' => ['nullable', 'string'],
            'has_expiration' => ['nullable', 'boolean'],
            'needs_serial' => ['nullable', 'boolean'],
            'featured_media_id' => ['required_without:parent_id', 'integer', 'exists:media,id'],
            'gallery_media_ids' => ['nullable', 'array'],
            'gallery_media_ids.*' => ['integer', 'exists:media,id'],
            'product_files' => ['nullable', 'array'],
            'product_files.*.media_id' => ['required', 'integer', 'exists:media,id'],
            'product_files.*.title' => ['nullable', 'string'],
            'product_files.*.reupload_on_replacement' => ['nullable', 'boolean'],
        ];
    }
}
