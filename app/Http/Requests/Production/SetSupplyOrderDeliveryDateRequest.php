<?php

namespace App\Http\Requests\Production;

use Illuminate\Foundation\Http\FormRequest;

class SetSupplyOrderDeliveryDateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'promised_delivery_date' => ['required', 'string'],
            'deliverer_name' => ['required', 'string', 'max:255'],
            'delivery_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
        ];
    }
}
