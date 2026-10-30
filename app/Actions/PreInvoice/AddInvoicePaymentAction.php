<?php

namespace App\Actions\PreInvoice;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Models\Invoice;
use Illuminate\Validation\ValidationException;

/**
 * Sales adds a payment to an existing order (e.g. to push the paid share up to
 * the conversion threshold). The payment starts pending (or paid for cash) and
 * is later approved/rejected by finance.
 */
class AddInvoicePaymentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Invoice $invoice, array $data, ?int $createdBy = null): Invoice
    {
        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ پرداخت باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        $method = PaymentMethod::from($data['method']);
        $role = isset($data['role']) ? PaymentRole::from($data['role']) : PaymentRole::Settlement;

        (new RecordInvoicePaymentAction)->execute($invoice, $role, $method, $amount, $data, $createdBy);

        return $invoice->fresh(['payments']);
    }
}
