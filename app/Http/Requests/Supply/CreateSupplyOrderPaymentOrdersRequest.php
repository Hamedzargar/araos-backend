<?php

namespace App\Http\Requests\Supply;

use App\Enums\SupplyOrderStatus;
use App\Models\SupplyOrderRequest;
use App\Rules\JalaliDate;
use App\Support\SupplyOrderPaymentOrderGuard;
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
            'mismatch_type' => ['nullable', Rule::in(array_keys(config('supply_order.mismatch_types', [])))],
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

                if (! $request instanceof SupplyOrderRequest) {
                    return;
                }

                $order = $request->supplyOrder;

                if ($order === null) {
                    $validator->errors()->add('payment_request', 'سفارش تامین یافت نشد.');

                    return;
                }

                if ($order->status === SupplyOrderStatus::Cancelled) {
                    $validator->errors()->add(
                        'payment_request',
                        'برای سفارش تامین لغو شده امکان ایجاد دستور پرداخت وجود ندارد.',
                    );

                    return;
                }

                if ($order->isFree()) {
                    $validator->errors()->add(
                        'payment_request',
                        'این سفارش تامین رایگان است و نیازی به دستور پرداخت ندارد.',
                    );

                    return;
                }

                $hasMismatch = $request->system_amount !== null
                    && $request->document_amount !== null
                    && (float) $request->document_amount !== (float) $request->system_amount;

                // The mismatch type belongs to the payment request and is stored
                // once (on the first payment-order creation). Later payment orders
                // do not need it.
                $topLevelType = $this->input('mismatch_type');
                $orderType = collect($this->input('orders', []))
                    ->pluck('mismatch_type')
                    ->filter()
                    ->first();
                $providedType = $topLevelType ?? $orderType;
                $errorKey = $topLevelType !== null ? 'mismatch_type' : 'orders.0.mismatch_type';

                if ($hasMismatch && $request->mismatch_type === null && $providedType === null) {
                    $validator->errors()->add($errorKey, 'نوع مغایرت الزامی است.');
                }

                if (! $hasMismatch && $providedType !== null) {
                    $validator->errors()->add($errorKey, 'این سفارش مغایرت ندارد؛ نوع مغایرت نباید ثبت شود.');
                }

                SupplyOrderPaymentOrderGuard::validate(
                    $validator,
                    $request,
                    $this->input('orders', []),
                );
            },
        ];
    }
}
