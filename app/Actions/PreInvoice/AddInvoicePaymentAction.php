<?php

namespace App\Actions\PreInvoice;

use App\Actions\Wallet\DebitCustomerWalletAction;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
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
        if ($invoice->status === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages([
                'invoice' => 'برای سفارش لغو شده امکان ثبت پرداخت وجود ندارد.',
            ]);
        }

        $amount = round((float) $data['amount'], 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'مبلغ پرداخت باید بزرگ‌تر از صفر باشد.',
            ]);
        }

        $method = PaymentMethod::from($data['method']);
        $role = isset($data['role']) ? PaymentRole::from($data['role']) : PaymentRole::Settlement;

        if ($method === PaymentMethod::Wallet) {
            $remaining = $invoice->remainingPayableAmount();

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'مبلغ پرداخت نمی‌تواند از مانده سفارش بیشتر باشد.',
                ]);
            }

            (new DebitCustomerWalletAction)->execute(
                $invoice->customer_id,
                $amount,
                $invoice,
                "پرداخت با کیف پول برای پیش‌فاکتور {$invoice->pre_invoice_code}",
                $createdBy,
            );

            (new RecordInvoicePaymentAction)->execute(
                $invoice,
                $role,
                $method,
                $amount,
                array_merge($data, ['source' => PaymentSource::Wallet->value]),
                $createdBy,
                PaymentStatus::Paid,
                now(),
            );

            return $invoice->fresh(['payments']);
        }

        (new RecordInvoicePaymentAction)->execute($invoice, $role, $method, $amount, $data, $createdBy);

        return $invoice->fresh(['payments']);
    }
}
