<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderRequestStatus;
use App\Models\SupplyOrderRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierBankSnapshot;
use App\Support\SupplyOrderAmountGuard;
use Illuminate\Validation\ValidationException;

class UpdateSupplyOrderPaymentRequestReceiptAction
{
    public function execute(SupplyOrderRequest $request, array $data): SupplyOrderRequest
    {
        if ($request->status !== SupplyOrderRequestStatus::NotRequired) {
            throw ValidationException::withMessages([
                'payment_request' => 'فقط درخواست‌های بدون نیاز به تایید قابل ویرایش فیش هستند.',
            ]);
        }

        $document = $data['document_amount'] !== null
            ? (float) $data['document_amount']
            : ($request->document_amount !== null ? (float) $request->document_amount : null);

        $requested = isset($data['requested_amount']) && $data['requested_amount'] !== null
            ? (float) $data['requested_amount']
            : ($request->requested_amount !== null ? (float) $request->requested_amount : null);

        SupplyOrderAmountGuard::assertRequestedWithinDocument($document, $requested);

        $bankSnapshot = $request->bank_snapshot;

        if ($this->hasBankInput($data)) {
            $bankSnapshot = (new SupplierBankSnapshot)->resolve($request->supplyOrder->supplier, $data);
        }

        $request->update([
            'invoice_media_id' => $data['receipt_media_id'] ?? $request->invoice_media_id,
            'document_amount' => $data['document_amount'] ?? $request->document_amount,
            'requested_amount' => $requested,
            'bank_snapshot' => $bankSnapshot,
            'status' => SupplyOrderRequestStatus::Pending->value,
        ]);

        $actor = Notifier::actor();
        $order = $request->supplyOrder;

        if ($order) {
            Notifier::toAdmins(
                Notifier::withPermission(
                    'finance.supply-order-payment-requests.manage',
                    'finance.supply-order-payment-requests.view',
                    'supply.manager',
                    'supply.printed-manager',
                ),
                NotificationCatalog::supplyOrderPaymentRequestReceiptUploaded($order, $request, $actor),
                $actor,
            );
        }

        return $request->fresh(['invoiceMedia']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasBankInput(array $data): bool
    {
        foreach (['supplier_bank_account_id', 'bank_name', 'bank_account_holder', 'bank_account_number', 'bank_card_number', 'bank_sheba_number'] as $key) {
            if (! empty($data[$key])) {
                return true;
            }
        }

        return false;
    }
}
