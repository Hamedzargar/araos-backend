<?php

namespace App\Http\Resources;

use App\Enums\CouponStatus;
use App\Enums\CreditStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStatus;
use App\Support\JalaliDate;
use App\Support\LeadOptions;
use App\Support\SupplyOrderWorkflow;
use Illuminate\Http\Request;

class InvoiceCancellationRequestDetailResource extends InvoiceCancellationRequestResource
{
    public function toArray(Request $request): array
    {
        $invoice = $this->invoice;
        $customer = $invoice?->customer;

        $creditAmount = $invoice
            ? (float) $invoice->credits
                ->whereNotIn('status', [CreditStatus::Cancelled, CreditStatus::Rejected])
                ->sum(fn ($credit) => (float) ($credit->approved_amount ?? $credit->requested_amount))
            : 0.0;

        $paidAmount = $invoice?->refundablePaidAmount() ?? 0.0;

        $supplyOrders = $invoice?->supplyOrders ?? collect();
        $workflow = new SupplyOrderWorkflow;
        $inProgressSupplyOrders = $supplyOrders
            ->filter(fn ($order) => ! in_array($order->status, [SupplyOrderStatus::Cancelled, SupplyOrderStatus::Delivered], true)
                && $order->warehouse_status === null
                && $workflow->isDone($order, SupplyOrderStageKey::Buying))
            ->count();

        $primaryContact = $customer?->customerUsers
            ?->sortByDesc('is_default')
            ->first()
            ?->user;

        return array_merge(parent::toArray($request), [
            'invoice' => $invoice ? [
                'id' => $invoice->id,
                'pre_invoice_code' => $invoice->pre_invoice_code,
                'number' => (string) $invoice->id,
                'status' => $invoice->status?->value,
                'status_label' => $invoice->status?->label(),
                'total' => (float) $invoice->total,
                'quantity' => (int) $invoice->items->sum('quantity'),
                'coupon_amount' => $invoice
                    ? (float) $invoice->coupons()->whereIn('status', [
                        CouponStatus::Used->value,
                        CouponStatus::Cancelled->value,
                    ])->sum('amount')
                    : 0.0,
                'credit_amount' => $creditAmount,
                'paid_amount' => $paidAmount,
                'created_at' => JalaliDate::toJalaliDateTime($invoice->created_at),
            ] : null,
            'customer' => $customer ? [
                'id' => $customer->id,
                'legal_name' => $customer->legal_name,
                'national_id' => $customer->national_id,
                'economic_code' => $customer->economic_code,
                'trade_name' => $customer->trade_name,
                'industry' => $customer->industry,
                'industry_label' => LeadOptions::label('industry', $customer->industry),
                'contact' => $primaryContact ? [
                    'full_name' => trim($primaryContact->first_name.' '.$primaryContact->last_name),
                    'phone' => $primaryContact->phone_number,
                    'email' => $primaryContact->email,
                ] : null,
            ] : null,
            'supply_orders' => [
                'total' => $supplyOrders->count(),
                'in_progress' => $inProgressSupplyOrders,
            ],
            'refund_preview' => [
                'paid_amount' => $paidAmount,
                'cancellation_penalty' => 0,
                'refund_amount' => $paidAmount,
                'formula' => 'max(0, paid_amount - cancellation_penalty)',
                'message' => 'در صورت تایید لغو، مبلغ '.number_format($paidAmount).' ریال به کیف پول مشتری بازمی‌گردد.',
            ],
        ]);
    }
}
