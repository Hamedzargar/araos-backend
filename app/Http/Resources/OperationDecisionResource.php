<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OperationDecisionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->decided_at === null ? 'pending' : 'completed',
            'status_label' => $this->decided_at === null ? 'در انتظار تصمیم' : 'تصمیم‌گیری شده',
            'invoice_id' => $this->invoice_id,
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'delay_cause' => $this->delay_cause?->value,
            'delay_cause_label' => $this->delay_cause?->label(),
            'delayed_quantity' => $this->delayed_quantity,
            'supply_decision' => $this->supply_decision,
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->whenLoaded('supplier', fn () => [
                'id' => $this->supplier->id,
                'name' => $this->supplier->name,
            ]),
            'production_slot_id' => $this->production_slot_id,
            'production_slot' => $this->whenLoaded('productionSlot', fn () => [
                'id' => $this->productionSlot->id,
                'date' => JalaliDate::toJalaliDate($this->productionSlot->date),
                'shift' => $this->productionSlot->shift?->value,
                'shift_label' => $this->productionSlot->shift?->label(),
            ]),
            'delayed_supply_order_id' => $this->delayed_supply_order_id,
            'delayed_supply_orders' => $this->whenLoaded('delayedSupplyOrders', fn () => $this->delayedSupplyOrders->map(fn ($order) => [
                'id' => $order->id,
                'supplier_id' => $order->supplier_id,
                'status' => $order->status?->value,
                'status_label' => $order->status?->label(),
                'expected_date' => JalaliDate::toJalaliDate($order->expected_date),
                'is_delayed' => (bool) $order->is_delayed,
            ])->values()),
            'delayed_batch_id' => $this->delayed_batch_id,
            'delayed_batch' => $this->whenLoaded('delayedBatch', fn () => $this->delayedBatch ? [
                'id' => $this->delayedBatch->id,
                'quantity' => (int) $this->delayedBatch->quantity,
                'status' => $this->delayedBatch->status?->value,
                'status_label' => $this->delayedBatch->status?->label(),
                'production_slot_id' => $this->delayedBatch->production_slot_id,
                'is_delayed' => (bool) $this->delayedBatch->is_delayed,
            ] : null),
            'delayed_batches' => $this->whenLoaded('delayedBatches', fn () => $this->delayedBatches->map(fn ($batch) => [
                'id' => $batch->id,
                'quantity' => (int) $batch->quantity,
                'status' => $batch->status?->value,
                'status_label' => $batch->status?->label(),
                'production_slot_id' => $batch->production_slot_id,
                'is_delayed' => (bool) $batch->is_delayed,
            ])->values()),
            'notes' => $this->notes,
            'decided_by' => $this->decided_by,
            'decided_at' => JalaliDate::toJalaliDateTime($this->decided_at),
            'created_at' => JalaliDate::toJalaliDateTime($this->created_at),
        ];
    }
}
