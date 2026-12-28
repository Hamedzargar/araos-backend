<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\PreInvoiceStageKey;
use App\Support\JalaliDate;
use App\Support\PreInvoiceStageState;
use App\Support\SaleMethods;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PreInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $stages = $this->stages();

        return [
            'id' => $this->id,
            'pre_invoice_code' => $this->pre_invoice_code,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'is_invoice' => $this->status?->isInvoice() ?? false,
            'customer_approved' => (bool) $this->customer_approved,
            'supply_done' => (bool) $this->supply_done,
            'design_done' => (bool) $this->design_done,
            'is_delayed' => (bool) $this->is_delayed,
            'delayed_delivery_date' => JalaliDate::toJalaliDate($this->delayed_delivery_date),
            'delay_cause' => $this->delay_cause?->value,
            'delay_cause_label' => $this->delay_cause?->label(),
            'sla_media_id' => $this->sla_media_id,
            'sla_url' => $this->sla?->getUrl(),
            'sla_uploaded_at' => JalaliDate::toJalaliDateTime($this->sla_uploaded_at),

            'lead_id' => $this->lead_id,
            'lead' => $this->whenLoaded('lead', fn () => $this->lead ? [
                'id' => $this->lead->id,
                'full_name' => $this->lead->contactName(),
            ] : null),

            // Snapshotted customer / person (readonly on the document).
            'customer_id' => $this->customer_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'customer_user' => new CustomerUserResource($this->whenLoaded('customerUser')),

            'delivery_method' => $this->delivery_method?->value,
            'delivery_method_label' => $this->delivery_method?->label(),
            'delivery_mode' => $this->delivery_mode?->value,
            'delivery_mode_label' => $this->delivery_mode?->label(),
            'delivery_address' => new CustomerAddressResource($this->whenLoaded('deliveryAddress')),

            'sale_method' => $this->sale_method,
            'sale_method_label' => SaleMethods::label($this->sale_method),
            'sale_method_rate' => SaleMethods::rate($this->sale_method),
            'payment_mode' => $this->payment_mode?->value,
            'payment_mode_label' => $this->payment_mode?->label(),

            'items_subtotal' => (float) $this->items_subtotal,
            'vip_amount' => (float) $this->vip_amount,
            'sale_method_amount' => (float) $this->sale_method_amount,
            'tax_amount' => (float) $this->tax_amount,
            'discount_amount' => (float) $this->discount_amount,
            'extra_fees_amount' => $this->whenLoaded('items', fn () => $this->extraFeesAmount()),
            'total' => (float) $this->total,
            'advance_amount' => (float) $this->advance_amount,
            'remaining_amount' => (float) $this->remaining_amount,

            'notes' => $this->notes,
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'created_by' => $this->created_by,
            'creator' => $this->whenLoaded('creator', fn () => $this->creator ? [
                'id' => $this->creator->id,
                'full_name' => trim($this->creator->first_name.' '.$this->creator->last_name),
            ] : null),
            'issued_at' => JalaliDate::toJalaliDateTime($this->issued_at),
            'valid_until' => JalaliDate::toJalaliDateTime($this->valid_until),

            'items' => InvoiceItemResource::collection($this->whenLoaded('items')),
            'payments' => InvoicePaymentResource::collection($this->whenLoaded('payments')),
            'credit' => $this->whenLoaded('latestCredit', fn () => $this->latestCredit ? [
                'id' => $this->latestCredit->id,
                'status' => $this->latestCredit->status?->value,
                'status_label' => $this->latestCredit->status?->label(),
                'requested_amount' => (float) $this->latestCredit->requested_amount,
                'approved_amount' => $this->latestCredit->approved_amount !== null ? (float) $this->latestCredit->approved_amount : null,
                'due_date' => JalaliDate::toJalaliDate($this->latestCredit->due_date),
                'credit_code' => $this->latestCredit->credit_code,
            ] : null),
            'credits' => CreditResource::collection($this->whenLoaded('credits')),
            'coupons' => $this->whenLoaded('coupons', fn () => $this->coupons->map(fn ($coupon) => [
                'id' => $coupon->id,
                'code' => $coupon->code,
                'amount' => (float) $coupon->amount,
                'status' => $coupon->status?->value,
                'status_label' => $coupon->status?->label(),
            ])->values()),

            // Sale-side tracking: SLA, customer approval, payment progress.
            'tracking' => [
                'sla_uploaded' => $this->sla_media_id !== null,
                'customer_approved' => (bool) $this->customer_approved,
                'paid_amount' => $this->totalPaid(),
                'credited_amount' => $this->approvedCreditsAmount(),
                'coupon_discount_amount' => $this->couponDiscountAmount(),
                'conversion_base_amount' => $this->conversionBaseAmount(),
                'conversion_paid_amount' => $this->conversionPaidAmount(),
                'paid_percent' => $this->conversionBaseAmount() > 0
                    ? round($this->conversionPaidAmount() / $this->conversionBaseAmount() * 100, 2)
                    : 0.0,
                'threshold_percent' => round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2),
                'finance_approved' => $this->status?->isInvoice() ?? false,
                'has_rejected_payment' => $this->hasRejectedPayment(),
                'has_registered_payment' => $this->hasRegisteredPayment(),
            ],

            'cancellation' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest
                ? new InvoiceCancellationRequestResource($this->latestCancellationRequest)
                : null),
            'cancellation_status' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->value),
            'cancellation_status_label' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->label()),
            'cancellation_pending' => $this->whenLoaded('latestCancellationRequest', fn () => $this->latestCancellationRequest?->status?->value === 'pending'),
            'can_request_cancellation' => in_array($this->status, [
                InvoiceStatus::PreInvoice,
                InvoiceStatus::FinanceApproved,
                InvoiceStatus::Supply,
                InvoiceStatus::Production,
            ], true)
                && ! $this->hasPendingPayment()
                && ! $this->hasPaymentDecisionRequired()
                && ! $this->hasPendingCancellationRequest(),

            // Detailed pipeline stages (checklist). Each row carries the derived
            // state so the frontend can render the label and gate its button.
            'stages' => $stages,
            'stages_progress' => [
                'done' => collect($stages)->where('state', 'done')->count(),
                'total' => count($stages),
            ],

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
            'updated_at' => JalaliDate::toJalaliDateTime($this->updated_at),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function stages(): array
    {
        return collect(PreInvoiceStageState::ORDER)->map(function (PreInvoiceStageKey $key) {
            $state = PreInvoiceStageState::for($this->resource, $key);

            $stage = [
                'key' => $key->value,
                'label' => $key->label(),
                'state' => $state['state'],
                'state_label' => $state['state_label'],
                'next_action' => $state['next_action'],
                'next_action_label' => $state['next_action_label'],
                'can_act' => $state['can_act'],
                'blocked_reason' => $state['blocked_reason'],
            ];

            if ($key === PreInvoiceStageKey::Payment) {
                $stage['payments_count'] = $this->resource->activePaymentCount();
            }

            if ($key === PreInvoiceStageKey::Settlement) {
                $stage['remaining_amount'] = (int) $this->resource->remainingPayableAmount();
            }

            return $stage;
        })->values()->all();
    }
}
