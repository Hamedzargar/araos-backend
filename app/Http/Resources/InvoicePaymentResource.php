<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoicePaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role?->value,
            'role_label' => $this->role?->label(),
            'method' => $this->method?->value,
            'method_label' => $this->method?->label(),
            'amount' => (float) $this->amount,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'decision_required' => $this->decisionRequired(),
            'decision_type' => $this->decisionType(),
            'decision_date' => JalaliDate::toJalaliDate($this->decisionDate()),
            'allowed_actions' => $this->allowedDecisionActions(),
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'credit_id' => $this->credit_id,
            'credit_code' => $this->whenLoaded('credit', fn () => $this->credit?->credit_code),
            'due_date' => JalaliDate::toJalaliDate($this->due_date),
            'paid_at' => JalaliDate::toJalaliDateTime($this->paid_at),
            'payment_date' => JalaliDate::toJalaliDate($this->payment_date),
            'check_number' => $this->check_number,
            'check_due_date' => JalaliDate::toJalaliDate($this->check_due_date),
            'bank_name' => $this->bank_name,
            'bank_account_id' => $this->bank_account_id,
            'transfer_reference' => $this->transfer_reference,
            'receipt_media_id' => $this->receipt_media_id,
            'receipt_url' => $this->receipt?->getUrl(),
            'rejection_reason_id' => $this->rejection_reason_id,
            'rejection_reason_title' => $this->rejection_reason_title,
            'rejection_notes' => $this->rejection_notes,
            'rejected_at' => JalaliDate::toJalaliDateTime($this->rejected_at),
            'rejected_by' => $this->rejected_by,
            'notes' => $this->notes,
        ];
    }
}
