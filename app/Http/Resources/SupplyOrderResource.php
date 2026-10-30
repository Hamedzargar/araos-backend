<?php

namespace App\Http\Resources;

use App\Enums\SupplyOrderStageStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplyOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
                'legal_name' => $this->supplier->legal_name,
                'national_id' => $this->supplier->national_id,
                'account_holder' => $this->supplier->account_holder,
                'account_number' => $this->supplier->account_number,
                'card_number' => $this->supplier->card_number,
                'sheba_number' => $this->supplier->sheba_number,
            ] : null),
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
            ] : null),
            'invoice_id' => $this->invoice_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'ordered_at' => JalaliDate::toJalaliDateTime($this->ordered_at),
            'delivered_at' => JalaliDate::toJalaliDateTime($this->delivered_at),

            // Workflow stages (checklist)
            'stages' => $this->whenLoaded('stages', fn () => $this->stages->map(fn ($stage) => [
                'key' => $stage->key?->value,
                'label' => $stage->key?->label(),
                'status' => $stage->status?->value,
                'status_label' => $stage->status?->label(),
                'started_at' => JalaliDate::toJalaliDateTime($stage->started_at),
                'completed_at' => JalaliDate::toJalaliDateTime($stage->completed_at),
                'rejected_at' => JalaliDate::toJalaliDateTime($stage->rejected_at),
                'notes' => $stage->notes,
            ])),
            'stages_progress' => $this->whenLoaded('stages', fn () => [
                'done' => $this->stages->where('status', SupplyOrderStageStatus::Done)->count(),
                'total' => $this->stages->count(),
            ]),

            'items_count' => $this->whenCounted('components'),
            'items' => InvoiceItemComponentResource::collection($this->whenLoaded('components')),
            'products' => $this->whenLoaded('components', fn () => $this->components
                ->map(fn ($component) => $component->product?->displayName())
                ->filter()
                ->unique()
                ->values()
                ->all()),
            'total_quantity' => $this->whenLoaded('components', fn () => (int) $this->components->sum('ordered_quantity')),

            // Settlement & credit (تسویه و اعتبار)
            'settlement_method' => $this->settlement_method,
            'invoice_type' => $this->invoice_type,
            'net_total' => $this->net_total !== null ? (float) $this->net_total : null,
            'tax_amount' => $this->tax_amount !== null ? (float) $this->tax_amount : null,
            'final_amount' => $this->final_amount !== null ? (float) $this->final_amount : null,
            'requested_amount' => $this->requested_amount !== null ? (float) $this->requested_amount : null,
            'payment_execution' => $this->payment_execution,
            'bank_account' => $this->bank_account,
            'check_beneficiary' => $this->check_beneficiary,
            'check_national_id' => $this->check_national_id,
            'check_due_date' => JalaliDate::toJalaliDate($this->check_due_date),
            'check_description' => $this->check_description,
            'invoice_media' => $this->whenLoaded('invoiceMedia', fn () => $this->invoiceMedia ? [
                'id' => $this->invoiceMedia->getKey(),
                'url' => $this->invoiceMedia->getUrl(),
                'file_name' => $this->invoiceMedia->file_name,
            ] : null),

            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
