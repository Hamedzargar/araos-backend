<?php

namespace App\Http\Requests\Supplier;

use App\Support\ProductRules;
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
            'goods_ids.*' => ['required', 'integer', ProductRules::variation()],
        ];
    }

    public function messages(): array
    {
        return [
            'goods_ids.*.exists' => 'فقط تنوع محصول را می‌توان به تأمین‌کننده متصل کرد',
        ];
    }
}
