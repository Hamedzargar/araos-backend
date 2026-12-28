<?php

namespace App\Http\Resources;

use App\Enums\CreditStatus;
use App\Enums\InvoiceStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lightweight card for the pre-invoice/invoice control-center list: order header
 * + item rows (bundle image/description, delivery date, quantity, line total).
 */
class PreInvoiceCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isInvoice = $this->status?->isInvoice() ?? false;

        return [
            'id' => $this->id,
            'order_number' => $this->id,
            'pre_invoice_code' => $this->pre_invoice_code,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_invoice' => $isInvoice,
            'stage' => $this->stage(),
            'stage_label' => $this->stageLabel(),
            'cancellation_status' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->value),
            'cancellation_status_label' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->label()),
            'cancellation_pending' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->value === 'pending'),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'can_request_cancellation' => in_array($this->status, [
                InvoiceStatus::PreInvoice,
                InvoiceStatus::FinanceApproved,
                InvoiceStatus::Supply,
                InvoiceStatus::Production,
            ], true)
                && ! $this->hasPendingPayment()
                && ! $this->hasPaymentDecisionRequired()
                && ! $this->hasPendingCancellationRequest(),
            'customer_approved' => (bool) $this->customer_approved,
            'supply_done' => (bool) $this->supply_done,
            'design_done' => (bool) $this->design_done,
            'paid_amount' => $this->totalPaid(),
            'discount_amount' => (float) $this->discount_amount,
            'total' => (float) $this->total,
            'remaining_amount' => (int) $this->remainingPayableAmount(),
            'credit' => $isInvoice ? null : ($this->relationLoaded('latestCredit')
                ? ($this->latestCredit ? [
                    'id' => $this->latestCredit->id,
                    'status' => $this->latestCredit->status?->value,
                    'status_label' => $this->latestCredit->status?->label(),
                    'requested_amount' => (float) $this->latestCredit->requested_amount,
                    'approved_amount' => $this->latestCredit->approved_amount !== null ? (float) $this->latestCredit->approved_amount : null,
                    'due_date' => JalaliDate::toJalaliDate($this->latestCredit->due_date),
                    'credit_code' => $this->latestCredit->credit_code,
                    'action' => 'view',
                    'can_request' => in_array($this->latestCredit->status, [CreditStatus::Rejected, CreditStatus::Cancelled], true),
                ] : ['id' => null, 'status' => null, 'action' => 'request', 'can_request' => true])
                : null),

            'expired' => $this->valid_until !== null
                && $this->valid_until->isPast()
                && ! in_array($this->status, [InvoiceStatus::Completed, InvoiceStatus::Cancelled], true),
            'valid_until' => JalaliDate::toJalaliDateTime($this->valid_until),
            'issued_at' => JalaliDate::toJalaliDateTime($this->issued_at),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? [
                'id' => $this->customer->id,
                'legal_name' => $this->customer->legal_name,
            ] : null),
            'items' => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'type' => $isInvoice ? 'invoice' : 'pre_invoice',
                'bundle_id' => $item->bundle_id,
                'bundle' => $item->bundle ? [
                    'id' => $item->bundle->id,
                    'name' => $item->bundle->name,
                    'slug' => $item->bundle->slug,
                    'bundle_type' => $item->bundle->bundle_type?->value,
                    'featured_image' => $item->bundle->getFirstMediaUrl('featured_image') ?: null,
                    'description' => $item->bundle->sale_description ?? $item->bundle->short_description,
                ] : null,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'line_total' => (float) $item->line_total,
                'delivery_timing' => $item->delivery_timing?->value,
                'delivery_timing_label' => $item->delivery_timing?->label(),
                'delivery_date' => JalaliDate::toJalaliDate($item->delivery_date),
            ]),
        ];
    }
}
