<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinanceDuePaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $invoice = $this->invoice;
        $paidAmount = $this->status?->value === 'paid' ? (float) $this->amount : 0.0;
        $latestDelivery = $invoice && $invoice->relationLoaded('items')
            ? $invoice->items->max('delivery_date')
            : null;

        return [
            'id' => $this->id,
            'invoice' => $invoice ? [
                'id' => $invoice->id,
                'pre_invoice_code' => $invoice->pre_invoice_code,
                'number' => $invoice->pre_invoice_code ?: (string) $invoice->id,
                'total' => (float) $invoice->total,
                'delivery_date' => JalaliDate::toJalaliDate($latestDelivery),
            ] : null,
            'customer' => $invoice?->customer ? [
                'id' => $invoice->customer->id,
                'legal_name' => $invoice->customer->legal_name,
            ] : null,
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'method' => $this->method?->value,
            'method_label' => $this->method?->label(),
            'amount' => (float) $this->amount,
            'paid_amount' => $paidAmount,
            'remaining_amount' => max(0, (float) $this->amount - $paidAmount),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'decision_required' => $this->decisionRequired(),
            'decision_type' => $this->decisionType(),
            'decision_date' => JalaliDate::toJalaliDate($this->decisionDate()),
            'allowed_actions' => $this->allowedDecisionActions(),
            'due_date' => JalaliDate::toJalaliDate($this->due_date),
            'check_due_date' => JalaliDate::toJalaliDate($this->check_due_date),
            'check_number' => $this->check_number,
            'paid_at' => JalaliDate::toJalaliDateTime($this->paid_at),
            'payment_date' => JalaliDate::toJalaliDate($this->payment_date),
            'last_payment_date' => JalaliDate::toJalaliDate($this->payment_date),
            'credit_id' => $this->credit_id,
            'credit_code' => $this->whenLoaded('credit', fn () => $this->credit?->credit_code),
            'credit' => $this->whenLoaded('credit', fn () => $this->credit ? [
                'id' => $this->credit->id,
                'code' => $this->credit->credit_code,
                'requested_amount' => (float) $this->credit->requested_amount,
                'approved_amount' => $this->credit->approved_amount !== null ? (float) $this->credit->approved_amount : null,
                'status' => $this->credit->status?->value,
                'status_label' => $this->credit->status?->label(),
            ] : null),
            'payments' => $this->whenLoaded('invoice', fn () => InvoicePaymentResource::collection($this->invoice->payments)),
            'notes' => $this->notes,
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
