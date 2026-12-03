<?php

namespace App\Http\Requests\Design;

use App\Enums\DesignControlStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDesignItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'design_control_status' => ['nullable', Rule::enum(DesignControlStatus::class)],
            'substituted_product_id' => ['nullable', 'integer', 'exists:products,id'],
            'width' => ['nullable', 'numeric'],
            'height' => ['nullable', 'numeric'],
            'box_dimensions' => ['nullable', 'string', 'max:255'],
            'box_material' => ['nullable', 'string', 'max:255'],
            'item_type' => ['nullable', 'string', 'max:255'],
            'has_substituted_goods' => ['nullable', 'boolean'],
            'substitution_reason' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'approved' => ['nullable', 'boolean'],
            'media_ids' => ['nullable', 'array'],
            'media_ids.*' => ['integer', 'exists:media,id'],
            'files' => ['nullable', 'array'],
            'files.*.snapshot_file_id' => ['required', 'integer'],
            'files.*.media_id' => ['required', 'integer', 'exists:media,id'],
        ];
    }
}
