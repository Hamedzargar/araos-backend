<?php

namespace App\Actions\Supply;

use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\SupplyOrder;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * The supplier accepts a supply order (completes the required data). The order
 * moves to "in progress" (`buying` stage). The supplier may submit the invoice +
 * amount now or later.
 */
class AcceptSupplyOrderAction
{
    public function execute(SupplyOrder $order): SupplyOrder
    {
        $order->update(['supplier_accepted_at' => $order->supplier_accepted_at ?? now()]);

        $order->stages()
            ->where('key', SupplyOrderStageKey::Buying->value)
            ->update([
                'status' => SupplyOrderStageStatus::InProgress->value,
                'started_at' => now(),
            ]);

        $actor = Notifier::actor();

        Notifier::toAdmins(
            Notifier::withPermission('supply.officer', 'supply.printed-officer', 'supply.manager', 'supply.printed-manager'),
            NotificationCatalog::supplyOrderAccepted($order, $actor),
            $actor,
        );

        return $order->fresh();
    }
}
