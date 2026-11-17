<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use App\Support\ProductionBatchMetrics;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionFinalizedBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $healthy = (int) ($this->healthy_units_count ?? 0);

        return [
            'id' => $this->id,
            'production_number' => $this->id,
            'bundle' => $this->whenLoaded('invoiceItem.bundle', fn () => $this->invoiceItem?->bundle ? [
                'id' => $this->invoiceItem->bundle->id,
                'name' => $this->invoiceItem->bundle->name,
                'featured_image' => $this->invoiceItem->bundle->getFirstMediaUrl('featured_image') ?: null,
            ] : null),
            'invoice' => $this->whenLoaded('invoiceItem', fn () => $this->invoiceItem?->invoice ? [
                'id' => $this->invoiceItem->invoice->id,
                'number' => $this->invoiceItem->invoice->pre_invoice_code ?: (string) $this->invoiceItem->invoice->id,
                'pre_invoice_code' => $this->invoiceItem->invoice->pre_invoice_code,
                'status' => $this->invoiceItem->invoice->status?->value,
                'status_label' => $this->invoiceItem->invoice->status?->label(),
                'supply_done' => (bool) $this->invoiceItem->invoice->supply_done,
                'design_done' => (bool) $this->invoiceItem->invoice->design_done,
            ] : null),
            'customer' => $this->whenLoaded('invoiceItem.invoice.customer', fn () => $this->invoiceItem?->invoice?->customer ? [
                'id' => $this->invoiceItem->invoice->customer->id,
                'legal_name' => $this->invoiceItem->invoice->customer->legal_name,
            ] : null),
            'slot' => $this->whenLoaded('slot', fn () => $this->slot ? [
                'id' => $this->slot->id,
                'date' => JalaliDate::toJalaliDate($this->slot->date),
                'shift' => $this->slot->shift?->value,
                'shift_label' => $this->slot->shift?->label(),
            ] : null),
            'production_line' => $this->production_line?->value,
            'production_line_label' => $this->production_line?->label(),
            'target_quantity' => (int) $this->quantity,
            'healthy_quantity' => $healthy,
            'assembled_quantity' => (int) ($this->assembled_units_count ?? 0),
            'scrap_records_count' => (int) ($this->scrap_records_count ?? 0),
            'scrapped_quantity' => (int) ($this->scrapped_quantity ?? 0),
            'stop_count' => $this->whenLoaded('productionStops', fn () => $this->productionStops->count()),
            'actual_seconds' => ProductionBatchMetrics::actualSeconds($this->resource),
            'elapsed_seconds' => ProductionBatchMetrics::actualSeconds($this->resource),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'delivery_status' => $this->delivered_to_delivery_at !== null ? 'delivered' : 'pending',
            'started_at' => JalaliDate::toJalaliDateTimeValue($this->started_at),
            'completed_at' => JalaliDate::toJalaliDateTimeValue($this->completed_at),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? [
                'id' => $this->completedBy->id,
                'name' => trim($this->completedBy->first_name.' '.$this->completedBy->last_name),
            ] : null),
            'delivered_to_delivery_at' => JalaliDate::toJalaliDateTime($this->delivered_to_delivery_at),
            'delivered_to_delivery_by' => $this->whenLoaded('deliveredToDeliveryBy', fn () => $this->deliveredToDeliveryBy ? [
                'id' => $this->deliveredToDeliveryBy->id,
                'name' => trim($this->deliveredToDeliveryBy->first_name.' '.$this->deliveredToDeliveryBy->last_name),
            ] : null),
        ];
    }
}
