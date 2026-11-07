<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'requested_amount' => (float) $this->requested_amount,
            'approved_amount' => $this->approved_amount !== null ? (float) $this->approved_amount : null,
            'due_date' => JalaliDate::toJalaliDate($this->due_date),
            'sale_note' => $this->sale_note,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'credit_code' => $this->credit_code,
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'pre_invoice_code' => $this->invoice->pre_invoice_code,
                'number' => $this->invoice->pre_invoice_code ?: (string) $this->invoice->id,
                'is_invoice' => $this->invoice->status?->isInvoice() ?? false,
                'type' => $this->invoice->status?->value,
                'type_label' => $this->invoice->status?->label(),
                'total' => (float) $this->invoice->total,
                'status' => $this->invoice->status?->value,
                'status_label' => $this->invoice->status?->label(),
            ] : null),
            'customer' => $this->whenLoaded('invoice', fn () => $this->invoice?->customer ? [
                'id' => $this->invoice->customer->id,
                'legal_name' => $this->invoice->customer->legal_name,
            ] : null),
            'signed_document' => $this->whenLoaded('signedMedia', fn () => $this->signedMedia ? [
                'id' => $this->signedMedia->getKey(),
                'url' => $this->signedMedia->getUrl(),
                'file_name' => $this->signedMedia->file_name,
            ] : null),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester ? [
                'id' => $this->requester->id,
                'name' => trim($this->requester->first_name.' '.$this->requester->last_name),
            ] : null),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver ? [
                'id' => $this->approver->id,
                'name' => trim($this->approver->first_name.' '.$this->approver->last_name),
            ] : null),
            'rejected_by' => $this->whenLoaded('rejector', fn () => $this->rejector ? [
                'id' => $this->rejector->id,
                'name' => trim($this->rejector->first_name.' '.$this->rejector->last_name),
            ] : null),
            'rejection' => [
                'reason_id' => $this->rejection_reason_id,
                'reason_title' => $this->rejection_reason_title,
                'notes' => $this->rejection_notes,
            ],
            'customer_confirmed_at' => JalaliDate::toJalaliDateTime($this->customer_confirmed_at),
            'document_uploaded_at' => JalaliDate::toJalaliDateTime($this->document_uploaded_at),
            'approved_at' => JalaliDate::toJalaliDateTime($this->approved_at),
            'rejected_at' => JalaliDate::toJalaliDateTime($this->rejected_at),
            'consumed_at' => JalaliDate::toJalaliDateTime($this->consumed_at),
            'paid_at' => JalaliDate::toJalaliDateTime($this->paid_at),
            'cancelled_at' => JalaliDate::toJalaliDateTime($this->cancelled_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
