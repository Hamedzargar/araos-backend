<?php

namespace App\Http\Requests\Admin;

use Illuminate\Validation\Rule;

class OrderTrendRequest extends TrendRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'type' => ['required', 'string', Rule::in(['pre_invoice', 'invoice'])],
        ]);
    }
}
