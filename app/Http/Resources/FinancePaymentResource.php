<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the finance approval listing: a single payment enriched with its
 * order (invoice) context. `current_payment` is this row's amount; `total_paid`
 * is the order's total paid across all its payments.
 */
class FinancePaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $invoice = $this->invoice;

        return [
            'id' => $this->id,
            'order_number' => $this->invoice_id,
            'pre_invoice_code' => $invoice?->pre_invoice_code,
            'customer' => $invoice?->customer ? [
                'id' => $invoice->customer->id,
                'legal_name' => $invoice->customer->legal_name,
            ] : null,
            'current_payment' => (float) $this->amount,
            'total_paid' => $invoice?->totalPaid() ?? 0.0,
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'method' => $this->method?->value,
            'method_label' => $this->method?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rejected_at' => JalaliDate::toJalaliDateTime($this->rejected_at),
            'rejected_by' => $this->rejected_by,
            'invoice_status' => $invoice?->status?->value,
            'invoice_status_label' => $invoice?->status?->label(),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
