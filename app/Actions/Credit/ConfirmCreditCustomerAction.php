<?php

namespace App\Actions\Credit;

use App\Enums\CreditStatus;
use App\Models\Credit;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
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

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('finance.credits.manage', 'sales.credits.manage'),
            NotificationCatalog::creditCustomerConfirmed($credit, $actor),
            $actor,
        );

        return $credit->fresh(['invoice.customer', 'signedMedia']);
    }
}
