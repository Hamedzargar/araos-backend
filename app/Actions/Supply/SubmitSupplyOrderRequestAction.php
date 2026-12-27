<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierBankSnapshot;
use Illuminate\Validation\ValidationException;

/**
 * The supplier submits a request: uploads the purchase invoice **and** states the
 * amount in one action. It waits for finance approval.
 */
class SubmitSupplyOrderRequestAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data): SupplyOrderRequest
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            throw ValidationException::withMessages([
                'supply_order' => 'برای سفارش تامین لغو شده امکان ثبت درخواست وجود ندارد.',
            ]);
        }

        if (! $order->supplier?->is_profile_completed) {
            throw ValidationException::withMessages([
                'supplier' => 'پروفایل تامین‌کننده تکمیل نشده است.',
            ]);
        }

        $request = $order->requests()->create([
            'invoice_media_id' => $data['invoice_media_id'] ?? null,
            'document_amount' => $data['document_amount'] ?? null,
            'requested_amount' => $data['requested_amount'] ?? null,
            'bank_snapshot' => (new SupplierBankSnapshot)->resolve($order->supplier, $data),
            'notes' => $data['notes'] ?? null,
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        $actor = Notifier::actor();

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
