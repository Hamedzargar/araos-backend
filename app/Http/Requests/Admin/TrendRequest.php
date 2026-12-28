<?php

namespace App\Http\Requests\Admin;

use App\Support\TrendSeries;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'bucket' => ['nullable', 'string', Rule::in(TrendSeries::BUCKETS)],
        ];
    }
}
