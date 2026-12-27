<?php

namespace App\Http\Resources;

use App\Enums\ProductionBatchSource;
use App\Enums\StockReservationStatus;
use App\Enums\Weekday;
use App\Support\JalaliDate;
use App\Support\ProductionBatchMetrics;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductionBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'production_number' => $this->id,
            'production_slot_id' => $this->production_slot_id,
            'slot' => $this->whenLoaded('slot', fn () => $this->slot ? [
                'id' => $this->slot->id,
                'date' => JalaliDate::toJalaliDate($this->slot->date),
                'weekday_label' => $this->slot->date ? Weekday::fromCarbon($this->slot->date)->label() : null,
                'shift' => $this->slot->shift?->value,
                'shift_label' => $this->slot->shift?->label(),
                'shift_start' => $this->slot->shift?->start(),
                'shift_end' => $this->slot->shift?->end(),
            ] : null),
            'invoice_item_id' => $this->invoice_item_id,
            'invoice_number' => $this->whenLoaded('invoiceItem', fn () => $this->invoiceItem?->invoice_id),
            'bundle' => $this->whenLoaded('invoiceItem', fn () => $this->invoiceItem?->bundle ? [
                'id' => $this->invoiceItem->bundle->id,
                'name' => $this->invoiceItem->bundle->name,
                'bundle_type' => $this->invoiceItem->bundle->bundle_type?->value,
                'featured_image' => $this->invoiceItem->bundle->getFirstMediaUrl('featured_image') ?: null,
            ] : null),
            // The brief from the design process (frozen snapshot + design edits).
            // Until design approves it, return the shape with no content (so the
            // frontend can render the "pending approval" state) instead of
            // leaking a previous/unapproved snapshot.
            'brief' => $this->whenLoaded('invoiceItem', function () {
                $brief = $this->invoiceItem?->designProject?->finalBrief;

                if (! $brief) {
                    return null;
                }

                if ($brief->approved_at === null) {
                    return [
                        'description' => null,
                        'image' => null,
                        'gallery' => [],
                        'notes' => null,
                        'files' => [],
                        'approved' => false,
                        'approved_at' => null,
                    ];
                }

                $gallery = $brief->snapshots['brief_gallery'] ?? [];

                return [
                    'description' => $brief->snapshots['brief_description'] ?? null,
                    'image' => $gallery[0]['url'] ?? null,
                    'gallery' => $gallery,
                    'notes' => $brief->notes,
                    'files' => $brief->getMedia('design')->map(fn ($media) => [
                        'id' => $media->getKey(),
                        'url' => $media->getUrl(),
                        'file_name' => $media->file_name,
                    ]),
                    'approved' => true,
                    'approved_at' => JalaliDate::toJalaliDateTime($brief->approved_at),
                ];
            }),
            'customer' => $this->whenLoaded('invoiceItem', fn () => $this->invoiceItem?->invoice?->customer ? [
                'id' => $this->invoiceItem->invoice->customer->id,
                'legal_name' => $this->invoiceItem->invoice->customer->legal_name,
            ] : null),
            'quantity' => $this->quantity,
            'total_quantity' => $this->quantity,
            'delivery_date' => $this->whenLoaded('invoiceItem', fn () => JalaliDate::toJalaliDate($this->invoiceItem?->delivery_date)),
            'qc' => $this->whenLoaded('units', fn () => $this->qcSummary()),
            'capacity_minutes' => $this->capacity_minutes,
            'source' => $this->source?->value,
            'source_label' => $this->source?->label(),
            'is_extra' => $this->source === ProductionBatchSource::Manual,
            'is_delayed' => $this->isDelayed(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'warehouse_receipt_ready' => $this->whenLoaded('items', fn () => $this->warehouseReceiptReady()),
            'production_line' => $this->production_line?->value,
            'production_line_label' => $this->production_line?->label(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(function ($item) {
                $required = (int) $item->required_quantity;
                // sady: مقدار پوشش‌داده‌شده = رزرو باقی‌مانده + مقدار صدورشده/تحویل‌شده به بچ
                $reserved = $this->reservedQuantityFor((int) $item->product_id)
                    + (int) $item->issued_quantity;

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product' => $item->relationLoaded('product') && $item->product ? [
                        'id' => $item->product->id,
                        'name' => $item->product->displayName(),
                        'sku' => $item->product->sku,
                        // sady: عکس محصول برای نمایش در جزییات بچ
                        'featured_image' => $item->product->resolvedFeaturedImageUrl(),
                        'unit_of_measure' => $item->product->unitOfMeasure ? [
                            'id' => $item->product->unitOfMeasure->id,
                            'name' => $item->product->unitOfMeasure->name,
                            'symbol' => $item->product->unitOfMeasure->symbol,
                        ] : null,
                    ] : null,
                    'required_quantity' => $required,
                    'per_product_quantity' => (int) round($required / max(1, $this->quantity)),
                    'reserved_quantity' => $reserved,
                    'shortage_quantity' => max(0, $required - $reserved),
                    'is_ready' => $reserved >= $required,
                    'issued_quantity' => $item->issued_quantity,
                ];
            })),
            'units' => ProductionUnitResource::collection($this->whenLoaded('units')),
            'scraps' => ScrapResource::collection($this->whenLoaded('scraps')),
            'started_at' => JalaliDate::toJalaliDateTimeValue($this->started_at),
            'completed_at' => JalaliDate::toJalaliDateTimeValue($this->completed_at),
            'elapsed_seconds' => ProductionBatchMetrics::elapsedSeconds($this->resource),
            'completed_by' => $this->whenLoaded('completedBy', fn () => $this->completedBy ? [
                'id' => $this->completedBy->id,
                'name' => trim($this->completedBy->first_name.' '.$this->completedBy->last_name),
            ] : null),
            'completion_notes' => $this->completion_notes,
            'delivered_to_delivery_at' => JalaliDate::toJalaliDateTime($this->delivered_to_delivery_at),
            'delivered_to_delivery_by' => $this->whenLoaded('deliveredToDeliveryBy', fn () => $this->deliveredToDeliveryBy ? [
                'id' => $this->deliveredToDeliveryBy->id,
                'name' => trim($this->deliveredToDeliveryBy->first_name.' '.$this->deliveredToDeliveryBy->last_name),
            ] : null),
            'delivery_status' => $this->delivered_to_delivery_at !== null ? 'delivered' : 'pending',
            'needs_reschedule' => (bool) $this->needs_reschedule,
            'stopped_at' => JalaliDate::toJalaliDateTime($this->stopped_at),
            'stop_reason' => $this->stop_reason,
            'stop_reason_id' => $this->stop_reason_id,
            'stop_reason_title' => $this->stop_reason_title,
            'stop_notes' => $this->stop_notes,
            'stopped_by' => $this->whenLoaded('stopper', fn () => $this->stopper ? [
                'id' => $this->stopper->id,
                'name' => trim($this->stopper->first_name.' '.$this->stopper->last_name),
            ] : null),
            'referred_at' => JalaliDate::toJalaliDateTime($this->referred_at),
            'referred_to' => $this->whenLoaded('referredTo', fn () => $this->referredTo ? [
                'id' => $this->referredTo->id,
                'name' => trim($this->referredTo->first_name.' '.$this->referredTo->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }

    /**
     * True when every batch item is fully covered by stock reserved for the invoice.
     */
    protected function warehouseReceiptReady(): bool
    {
        return $this->items->every(
            fn ($item) => ($this->reservedQuantityFor((int) $item->product_id) + (int) $item->issued_quantity)
                >= (int) $item->required_quantity
        );
    }

    /**
     * Remaining stock reserved for this invoice and product.
     */
    protected function reservedQuantityFor(int $productId): int
    {
        $invoice = $this->invoiceItem?->invoice;

        if (! $invoice || ! $invoice->relationLoaded('stockReservations')) {
            return 0;
        }

        return (int) $invoice->stockReservations
            ->where('product_id', $productId)
            ->where('status', StockReservationStatus::Reserved)
            ->sum(fn ($reservation) => $reservation->remaining());
    }
}
