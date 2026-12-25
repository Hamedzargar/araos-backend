<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Models\Admin;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderPaymentOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supply_order_id' => $this->supply_order_id,
            'supply_order_request_id' => $this->supply_order_request_id,
            'supplier_credit_id' => $this->supplier_credit_id,
            'is_supplier_credit' => $this->supplier_credit_id !== null,
            'amount' => (float) $this->amount,
            'due_date' => JalaliDate::toJalaliDate($this->due_date),
            'method' => $this->method,
            'method_label' => $this->method === 'supplier_credit'
                ? 'اعتبار تامین‌کننده'
                : ($this->method ? (PaymentMethod::tryFrom($this->method)?->label()) : null),
            'receipt_media_id' => $this->receipt_media_id,
            'receipt_url' => $this->receiptMedia?->getUrl(),
            'cheque_media_id' => $this->cheque_media_id,
            'cheque_url' => $this->chequeMedia?->getUrl(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'can_pay' => $this->canPay($request),
            'paid_at' => JalaliDate::toJalaliDateTime($this->paid_at),
            'supplier_approved_at' => JalaliDate::toJalaliDateTime($this->supplier_approved_at),
            'supplier_approved_by' => $this->supplier_approved_by,
            'is_supplier_approved' => $this->isSupplierApproved(),
            'is_rejected' => $this->isRejected(),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rejected_at' => JalaliDate::toJalaliDateTime($this->rejected_at),
            'rejected_by' => $this->rejectedBy ? [
                'id' => $this->rejectedBy->id,
                'name' => trim($this->rejectedBy->first_name.' '.$this->rejectedBy->last_name),
            ] : null,
            'payment_date' => JalaliDate::toJalaliDate($this->payment_date),
            'reference' => $this->reference,
            'bank_snapshot' => $this->bank_snapshot,
            'notes' => $this->notes,
            'supply_order' => $this->whenLoaded('supplyOrder', fn () => $this->supplyOrder ? [
                'id' => $this->supplyOrder->id,
                'product' => $this->supplyOrder->component?->product ? [
                    'id' => $this->supplyOrder->component->product->id,
                    'name' => $this->supplyOrder->component->product->displayName(),
                    'sku' => $this->supplyOrder->component->product->sku,
                ] : null,
                'supplier' => $this->supplyOrder->supplier ? [
                    'id' => $this->supplyOrder->supplier->id,
                    'name' => $this->supplyOrder->supplier->name,
                    'legal_name' => $this->supplyOrder->supplier->legal_name,
                ] : null,
                'invoice_frozen' => $this->supplyOrder->invoice
                    ? ($this->supplyOrder->invoice->status === InvoiceStatus::Cancelled || $this->supplyOrder->invoice->hasPendingCancellationRequest())
                    : false,
                'cancellation_pending' => $this->supplyOrder->invoice
                    ? $this->supplyOrder->invoice->hasPendingCancellationRequest()
                    : false,
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    protected function canPay(Request $request): bool
    {
        $actor = $request->user();

        if (! $actor instanceof Admin) {
            return false;
        }

        if ($this->status !== SupplyOrderPaymentOrderStatus::Pending) {
            return false;
        }

        return $actor->hasRole('super-admin')
            || $actor->getAllPermissions()->pluck('name')->contains('finance.supply-order-payment-orders.pay');
    }
}
