<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\SupplyOrder;
use App\Support\JalaliDate;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

/**
 * The supplier announces the date it will deliver on. The date is a promise to
 * the warehouse (readiness), not an actual delivery; the warehouse records the
 * real receipt later via warehouse approval.
 */
class SetSupplyOrderPromisedDeliveryDateAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        if (in_array($order->status, [SupplyOrderStatus::Delivered, SupplyOrderStatus::Cancelled], true)) {
            throw ValidationException::withMessages([
                'promised_delivery_date' => 'این سفارش در وضعیت قابل تغییر نیست.',
            ]);
        }

        $date = JalaliDate::parseDateInput($data['promised_delivery_date'] ?? null);

        if ($date === null) {
            throw ValidationException::withMessages([
                'promised_delivery_date' => 'تاریخ تحویل نامعتبر است.',
            ]);
        }

        if ($date->lt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                'promised_delivery_date' => 'تاریخ تحویل نمی‌تواند قبل از امروز باشد.',
            ]);
        }

        if ($order->expected_date !== null && $date->gt($order->expected_date)) {
            throw ValidationException::withMessages([
                'promised_delivery_date' => 'تاریخ تحویل نمی‌تواند بعد از تاریخ آماده‌سازی باشد.',
            ]);
        }

        $order->update([
            'promised_delivery_date' => $date->toDateString(),
            'deliverer_name' => $data['deliverer_name'] ?? null,
            'delivery_description' => $data['delivery_description'] ?? $data['description'] ?? null,
        ]);

        $order->stages()
            ->where('key', SupplyOrderStageKey::WarehouseDelivery->value)
            ->where('status', SupplyOrderStageStatus::Pending->value)
            ->update([
                'status' => SupplyOrderStageStatus::InProgress->value,
                'started_at' => now(),
            ]);

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('warehouses.manage', 'warehouses.manage.own', 'warehouses.view'),
            NotificationCatalog::incomingSupplyOrderAwaitingApproval($order, $actor),
            $actor,
        );

        return $order->fresh();
    }
}
