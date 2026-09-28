<?php

namespace App\Http\Requests\Supplier;

use Illuminate\Foundation\Http\FormRequest;

class AttachSupplierGoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'goods_ids' => ['required', 'array', 'min:1'],
            'goods_ids.*' => ['required', 'integer', 'exists:products,id'],
        ];
    }
}
