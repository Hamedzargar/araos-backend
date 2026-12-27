<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierBankSnapshot;
use App\Support\SupplyOrderAmountGuard;
use App\Support\SupplyOrderSystemAmount;
use Illuminate\Validation\ValidationException;

class CreateSupplyOrderPaymentRequestAction
{
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrderRequest
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'payment_request' => 'برای سفارش تامین لغو شده امکان ایجاد درخواست پرداخت وجود ندارد.',
            ]);
        }

        if ($order->requires_finance_approval !== true) {
            throw ValidationException::withMessages([
                'payment_request' => 'این سفارش نیاز به تایید مالی ندارد.',
            ]);
        }

        if (! $order->supplier?->is_profile_completed) {
            throw ValidationException::withMessages([
                'supplier' => 'پروفایل تامین‌کننده تکمیل نشده است.',
            ]);
        }

        // Creating a payment request implies the supplier accepted the order;
        // otherwise the buying stage would stay "pending" and the UI would keep
        // asking for acceptance even though finance already has work to do.
        if ($order->supplier_accepted_at === null) {
            (new AcceptSupplyOrderAction)->execute($order);
        }

        $hasActive = $order->requests()
            ->whereIn('status', [
                SupplyOrderRequestStatus::Pending->value,
                SupplyOrderRequestStatus::Approved->value,
            ])
            ->exists();

        if ($hasActive) {
            throw ValidationException::withMessages([
                'payment_request' => 'درخواست پرداخت فعالی برای این سفارش وجود دارد.',
            ]);
        }

        SupplyOrderAmountGuard::assertRequestedWithinDocument(
            isset($data['document_amount']) && $data['document_amount'] !== null ? (float) $data['document_amount'] : null,
            isset($data['requested_amount']) && $data['requested_amount'] !== null ? (float) $data['requested_amount'] : null,
        );

        $request = $order->requests()->create([
            'invoice_media_id' => $data['receipt_media_id'] ?? null,
            'document_amount' => $data['document_amount'],
            'requested_amount' => $data['requested_amount'],
            'system_amount' => (new SupplyOrderSystemAmount)->calculate($order),
            'approval_mode' => 'manual',
            'status' => SupplyOrderRequestStatus::Pending->value,
            'bank_snapshot' => (new SupplierBankSnapshot)->resolve($order->supplier, $data),
            'created_by' => $adminId,
        ]);

        $order->update(['finance_status' => SupplyOrderFinanceStatus::PendingFinance->value]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission(
                'finance.supply-order-payment-requests.manage',
                'finance.supply-order-payment-requests.view',
                'supply.manager',
                'supply.printed-manager',
            ),
            NotificationCatalog::supplyOrderPaymentRequestCreated($order, $request, $actor),
            $actor,
        );

        return $request;
    }
}
