<?php

namespace App\Actions\PreInvoice;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRole;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\BankAccount;

/**
 * Records a single payment row on an invoice. Shared by pre-invoice creation
 * and the sales "add payment" endpoint so the method-specific fields live in one
 * place. Every payment starts `pending` and must be approved by finance.
 */
class RecordInvoicePaymentAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(
        Invoice $invoice,
        PaymentRole $role,
        PaymentMethod $method,
        float $amount,
        array $data = [],
        ?int $createdBy = null,
        PaymentStatus $status = PaymentStatus::Pending,
        ?\DateTimeInterface $paidAt = null,
    ): InvoicePayment {
        return $invoice->payments()->create([
            'role' => $role->value,
            'method' => $method->value,
            'amount' => $amount,
            'status' => $status->value,
            'source' => $data['source'] ?? PaymentSource::Manual->value,
            'credit_id' => $data['credit_id'] ?? null,
            'paid_at' => $paidAt,
            'due_date' => $data['due_date'] ?? null,
            'payment_date' => $data['payment_date'] ?? null,
            'check_number' => $method === PaymentMethod::Check ? ($data['check_number'] ?? null) : null,
            'check_due_date' => $method === PaymentMethod::Check ? ($data['check_due_date'] ?? null) : null,
            'bank_account_id' => in_array($method, [PaymentMethod::Check, PaymentMethod::BankTransfer], true)
                ? ($data['bank_account_id'] ?? null)
                : null,
            'bank_name' => in_array($method, [PaymentMethod::Check, PaymentMethod::BankTransfer], true)
                ? (BankAccount::label($data['bank_account_id'] ?? null) ?? ($data['bank_name'] ?? null))
                : null,
            'transfer_reference' => $method === PaymentMethod::BankTransfer
                ? ($data['transfer_reference'] ?? null)
                : null,
            'receipt_media_id' => $data['receipt_media_id'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $createdBy,
        ]);
    }
}
