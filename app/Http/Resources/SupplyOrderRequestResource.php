<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderRequestStatus;
use App\Enums\SupplyOrderStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->supplyOrder;
        $component = $order?->component;
        $product = $component?->product;
        $paymentOrders = $this->relationLoaded('paymentOrders') ? $this->paymentOrders : collect();
        $hasActivePaymentOrders = $this->relationLoaded('paymentOrders')
            ? $paymentOrders->contains(fn ($order) => ! in_array($order->status, [
                SupplyOrderPaymentOrderStatus::Rejected,
                SupplyOrderPaymentOrderStatus::Cancelled,
            ], true))
            : $this->paymentOrders()
                ->whereNotIn('status', [
                    SupplyOrderPaymentOrderStatus::Rejected->value,
                    SupplyOrderPaymentOrderStatus::Cancelled->value,
                ])
                ->exists();
        $paymentOrdersTotal = (float) $paymentOrders->sum('amount');
        $latestPaymentOrder = $this->relationLoaded('paymentOrders')
            ? $paymentOrders->sortByDesc('id')->first()
            : $this->paymentOrders()->orderByDesc('id')->first();
        $paidAmount = (float) $paymentOrders
            ->filter(fn ($order) => $order->status === SupplyOrderPaymentOrderStatus::Paid)
            ->sum('amount');
        $documentAmount = (float) ($this->document_amount ?? $this->system_amount ?? $this->requested_amount ?? 0);
        $remainingAmount = max(0, $documentAmount - $paidAmount);
        $systemAmount = $this->system_amount !== null ? (float) $this->system_amount : null;
        $statedAmount = $this->document_amount !== null ? (float) $this->document_amount : null;
        $mismatchAmount = $systemAmount !== null && $statedAmount !== null
            ? round($statedAmount - $systemAmount, 2)
            : null;

        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'document_amount' => $this->document_amount !== null ? (float) $this->document_amount : null,
            'requested_amount' => $this->requested_amount !== null ? (float) $this->requested_amount : null,
            'system_amount' => $this->system_amount !== null ? (float) $this->system_amount : null,
            'mismatch_amount' => $mismatchAmount,
            'has_mismatch' => $mismatchAmount !== null && abs($mismatchAmount) > 0.0,
            'mismatch_type' => $this->mismatch_type,
            'mismatch_type_label' => $this->mismatch_type
                ? (config('supply_order.mismatch_types', [])[$this->mismatch_type] ?? null)
                : null,
            'mismatch_types' => $mismatchAmount !== null && abs($mismatchAmount) > 0.0
                ? collect(config('supply_order.mismatch_types', []))
                    ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])
                    ->values()
                : [],
            'can_create_payment_orders' => in_array($this->status, [
                SupplyOrderRequestStatus::Pending,
                SupplyOrderRequestStatus::Approved,
            ], true)
                && $order?->status !== SupplyOrderStatus::Cancelled
                && ! $order?->isFree(),
            'can_reject' => $this->status === SupplyOrderRequestStatus::Pending
                && ! $hasActivePaymentOrders,
            'approval_mode' => $this->approval_mode,
            'created_by' => $this->created_by,
            'bank_snapshot' => $this->bank_snapshot,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rejection_reason_id' => $this->rejection_reason_id,
            'notes' => $this->notes,
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),

            'supplier' => $order?->supplier ? [
                'id' => $order->supplier->id,
                'name' => $order->supplier->name,
                'legal_name' => $order->supplier->legal_name,
                'national_id' => $order->supplier->national_id,
                'economic_code' => $order->supplier->economic_code,
                'is_profile_completed' => (bool) $order->supplier->is_profile_completed,
                'account_holder' => $order->supplier->defaultBankAccount()?->account_holder,
                'account_number' => $order->supplier->defaultBankAccount()?->account_number,
                'card_number' => $order->supplier->defaultBankAccount()?->card_number,
                'sheba_number' => $order->supplier->defaultBankAccount()?->sheba_number,
            ] : null,

            'supply_order' => $order ? [
                'id' => $order->id,
                'product' => $product ? [
                    'id' => $product->id,
                    'name' => $product->displayName(),
                    'sku' => $product->sku,
                ] : null,
                'invoice_number' => $order->invoice_id ? (string) $order->invoice_id : null,
                'pre_invoice_code' => $order->invoice?->pre_invoice_code,
                'invoice_frozen' => $order->invoice
                    ? ($order->invoice->status === InvoiceStatus::Cancelled || $order->invoice->hasPendingCancellationRequest())
                    : false,
                'cancellation_pending' => $order->invoice
                    ? $order->invoice->hasPendingCancellationRequest()
                    : false,
                'invoice_type' => $order->invoice_type,
                'invoice_type_label' => $this->invoiceTypeLabel($order->invoice_type),
                'net_total' => $order->net_total !== null ? (float) $order->net_total : null,
                'tax_amount' => $order->tax_amount !== null ? (float) $order->tax_amount : null,
                'final_amount' => $order->final_amount !== null ? (float) $order->final_amount : null,
                'payment_execution' => $order->payment_execution,
                'payment_execution_label' => $this->paymentExecutionLabel($order->payment_execution),
                'delivery_date' => $component?->invoiceItem ? JalaliDate::toJalaliDate($component->invoiceItem->delivery_date) : null,
                'lead_time_normal' => $component?->leadTimes()['normal'] ?? null,
                'net_need' => $component ? (float) $component->quantity : null,
                'claimed_price' => $component?->claimedPrice(),
                'reference_invoice_number' => $this->invoiceMedia?->file_name,
                'reference_invoice_amount' => $this->document_amount !== null ? (float) $this->document_amount : null,
                'invoice_media' => $order->invoiceMedia ? [
                    'id' => $order->invoiceMedia->getKey(),
                    'url' => $order->invoiceMedia->getUrl(),
                    'file_name' => $order->invoiceMedia->file_name,
                ] : null,
            ] : null,

            'invoice_media' => $this->whenLoaded('invoiceMedia', fn () => $this->invoiceMedia ? [
                'id' => $this->invoiceMedia->getKey(),
                'url' => $this->invoiceMedia->getUrl(),
                'file_name' => $this->invoiceMedia->file_name,
            ] : null),

            'payments' => $order && $order->relationLoaded('payments') ? $order->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'method' => $payment->method,
                'method_label' => $payment->method ? PaymentMethod::tryFrom($payment->method)?->label() : null,
                'paid_at' => JalaliDate::toJalaliDateTime($payment->paid_at),
                'reference' => $payment->reference,
                'receipt_url' => null,
                'created_at' => JalaliDate::toJalaliDateTime($payment->created_at),
            ]) : [],

            'payment_orders' => SupplyOrderPaymentOrderResource::collection($this->whenLoaded('paymentOrders')),
            'payment_orders_total' => $paymentOrdersTotal,
            'payment_orders_count' => $paymentOrders->count(),
            'latest_payment_order_status' => $latestPaymentOrder?->status?->value,
            'latest_payment_order_status_label' => $latestPaymentOrder?->status?->label(),
            'paid_amount' => $paidAmount,
            'remaining_amount' => $remainingAmount,

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    protected function invoiceTypeLabel(?string $type): ?string
    {
        return match ($type) {
            'official' => 'رسمی',
            'unofficial' => 'غیررسمی',
            default => null,
        };
    }

    protected function paymentExecutionLabel(?string $execution): ?string
    {
        return match ($execution) {
            'bank_transfer' => 'انتقال بانکی',
            'check' => 'چک',
            default => null,
        };
    }
}
