<?php

namespace App\Http\Requests\Supply;

use App\Models\SupplyOrderRequest;
use App\Rules\JalaliDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreateSupplyOrderPaymentOrdersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'orders' => ['required', 'array', 'min:1'],
            'orders.*.amount' => ['required', 'numeric', 'min:0.01'],
            'orders.*.due_date' => ['nullable', new JalaliDate],
            'orders.*.method' => ['nullable', Rule::in(['cash', 'bank_transfer', 'check'])],
            'orders.*.reference' => ['nullable', 'string', 'max:255'],
            'orders.*.bank_snapshot' => ['nullable', 'array'],
            'orders.*.notes' => ['nullable', 'string'],
            'orders.*.mismatch_type' => ['nullable', Rule::in(array_keys(config('supply_order.mismatch_types', [])))],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $request = $this->route('supplyOrderRequest');
                $hasMismatch = $request instanceof SupplyOrderRequest
                    && $request->system_amount !== null
                    && $request->document_amount !== null
                    && (float) $request->document_amount !== (float) $request->system_amount;

                foreach ($this->input('orders', []) as $index => $order) {
                    $type = $order['mismatch_type'] ?? null;

                    if ($hasMismatch && $type === null) {
                        $validator->errors()->add(
                            "orders.{$index}.mismatch_type",
                            'انتخاب نوع مغایرت الزامی است.',
                        );
                    }

                    if (! $hasMismatch && $type !== null) {
                        $validator->errors()->add(
                            "orders.{$index}.mismatch_type",
                            'نوع مغایرت فقط برای درخواست دارای مغایرت مجاز است.',
                        );
                    }
                }
            },
        ];
    }
}
