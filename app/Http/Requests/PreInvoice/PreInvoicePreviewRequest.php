<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\SaleMethod;
use App\Http\Requests\PreInvoice\Concerns\ValidatesPreInvoiceSelections;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreInvoicePreviewRequest extends FormRequest
{
    use ValidatesPreInvoiceSelections;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return array_merge($this->cartItemRules(), $this->selectionRules(), [
            // Optional: when provided, the preview also returns the full totals
            // breakdown (sale-method %, tax, total).
            'sale_method' => ['nullable', Rule::enum(SaleMethod::class)],
            'coupon_codes' => ['nullable', 'array'],
            'coupon_codes.*' => ['string', 'max:100'],
            'wallet_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
    }
}
