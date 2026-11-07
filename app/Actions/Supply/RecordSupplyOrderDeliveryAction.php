<?php

namespace App\Actions\Supply;

use App\Actions\Production\DeliverSupplyOrderAction;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;
use App\Support\JalaliDate;
use Illuminate\Validation\ValidationException;

/**
 * Records a "delivered to warehouse" outcome: receipts stock, stores the
 * delivery details, and completes the `warehouse_delivery` stage.
 *
 * The delivered date must fall within [today, expected_date]; once the order is
 * overdue (today > expected_date) the admin must announce a delay or record a
 * "couldn't supply" instead.
 */
class RecordSupplyOrderDeliveryAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        if ($order->is_overdue) {
            throw ValidationException::withMessages([
                'delivered_date' => 'تاریخ آماده‌سازی گذشته است؛ باید تاخیر اعلام کنید یا عدم تامین را ثبت کنید.',
            ]);
        }

        $deliveredDate = $data['delivered_date'] ?? null;

        if ($deliveredDate !== null && $order->expected_date !== null) {
            $date = JalaliDate::parseDateInput($deliveredDate);

            if ($date !== null && ($date->lt(now()->startOfDay()) || $date->gt($order->expected_date))) {
                throw ValidationException::withMessages([
                    'delivered_date' => 'تاریخ تحویل باید بین امروز و تاریخ آماده‌سازی باشد.',
                ]);
            }
        }

        $component = $order->component;
        $quantity = $data['delivered_quantity'] ?? $component?->ordered_quantity ?? 0;

        (new DeliverSupplyOrderAction)->execute(
            $order,
            $component ? [$component->id => (int) $quantity] : [],
            $adminId,
        );

        $order->deliveries()->create([
            'delivered_date' => $deliveredDate,
            'deliverer_name' => $data['deliverer_name'] ?? null,
            'description' => $data['description'] ?? null,
            'created_by' => $adminId,
        ]);

        $order->stages()
            ->where('key', SupplyOrderStageKey::WarehouseDelivery->value)
            ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

        return $order->fresh();
    }
}
