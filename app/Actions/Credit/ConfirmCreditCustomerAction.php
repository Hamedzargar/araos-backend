<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Credit;
use Illuminate\Validation\ValidationException;

class ConfirmCreditCustomerAction
{
    public function execute(Credit $credit, array $data): Credit
    {
        if (! in_array($credit->status, [
            CreditStatus::Requested,
            CreditStatus::CustomerConfirmed,
        ], true)) {
            throw ValidationException::withMessages([
                'credit' => 'این درخواست در وضعیت فعلی قابل تایید مشتری نیست.',
            ]);
        }

        $credit->update([
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'],
            'customer_confirmed_at' => $credit->customer_confirmed_at ?? now(),
            'status' => CreditStatus::CustomerConfirmed->value,
        ]);

        return $credit->fresh(['invoice.customer', 'signedMedia']);
    }
}
