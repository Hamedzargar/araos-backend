<?php

namespace App\Http\Requests\PreInvoice;

use App\Enums\PaymentMode;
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
            // breakdown (sale-method %, tax, total, advance/remaining).
            'sale_method' => ['nullable', Rule::enum(SaleMethod::class)],
            'payment_mode' => ['nullable', Rule::enum(PaymentMode::class)],
        ]);
    }
}
