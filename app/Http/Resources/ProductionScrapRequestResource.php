<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionScrapRequestResource extends JsonResource
{
    public static function relations(): array
    {
        return [
            'batch.slot',
            'batch.invoiceItem.bundle',
            'batch.invoiceItem.invoice.customer',
            'scraps.product',
            'scraps.supplyOrder',
            'replacementBatch',
            'warehouse',
            'requester',
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'affected_units' => (int) $this->affected_units,
            'notes' => $this->notes,
            'batch' => $this->whenLoaded('batch', fn () => $this->batch ? [
                'id' => $this->batch->id,
                'production_number' => $this->batch->id,
                'production_line' => $this->batch->production_line?->value,
                'production_line_label' => $this->batch->production_line?->label(),
                'bundle' => $this->batch->invoiceItem?->bundle ? [
                    'id' => $this->batch->invoiceItem->bundle->id,
                    'name' => $this->batch->invoiceItem->bundle->name,
                ] : null,
                'customer' => $this->batch->invoiceItem?->invoice?->customer ? [
                    'id' => $this->batch->invoiceItem->invoice->customer->id,
                    'legal_name' => $this->batch->invoiceItem->invoice->customer->legal_name,
                ] : null,
                'slot' => $this->batch->slot ? [
                    'id' => $this->batch->slot->id,
                    'date' => JalaliDate::toJalaliDate($this->batch->slot->date),
                    'shift' => $this->batch->slot->shift?->value,
                    'shift_label' => $this->batch->slot->shift?->label(),
                ] : null,
            ] : null),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? [
                'id' => $this->warehouse->id,
                'name' => $this->warehouse->name,
            ] : null),
            'items' => ScrapResource::collection($this->whenLoaded('scraps')),
            'totals' => $this->whenLoaded('scraps', fn () => [
                'items_count' => $this->scraps->count(),
                'requested_quantity' => (int) $this->scraps->sum('quantity'),
                'issued_quantity' => (int) $this->scraps->sum('issued_quantity'),
                'supply_quantity' => (int) $this->scraps->sum('supply_quantity'),
            ]),
            'replacement_batch' => $this->whenLoaded('replacementBatch', fn () => $this->replacementBatch ? [
                'id' => $this->replacementBatch->id,
                'status' => $this->replacementBatch->status?->value,
                'status_label' => $this->replacementBatch->status?->label(),
                'quantity' => (int) $this->replacementBatch->quantity,
                'production_line' => $this->replacementBatch->production_line?->value,
                'production_line_label' => $this->replacementBatch->production_line?->label(),
            ] : null),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester ? [
                'id' => $this->requester->id,
                'name' => trim($this->requester->first_name.' '.$this->requester->last_name),
            ] : null),
            'completed_at' => JalaliDate::toJalaliDateTime($this->completed_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
