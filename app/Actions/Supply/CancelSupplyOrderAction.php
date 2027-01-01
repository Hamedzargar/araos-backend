<?php

namespace App\Actions\Supply;

use App\Actions\SupplierAccounting\CreateSupplierCreditAction;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Models\Admin;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\SupplierCapacityLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels an open supply order and releases its remaining supplier capacity and
 * stock reservations. Delivered orders cannot be cancelled.
 */
class CancelSupplyOrderAction
{
    public function execute(SupplyOrder $order, bool $requireFlag = false, ?string $cancellationNotes = null): SupplyOrder
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            return $order->fresh();
        }

        if ($order->warehouse_status !== null || $order->status === SupplyOrderStatus::Delivered) {
            throw ValidationException::withMessages([
                'supply_order' => 'پس از دریافت کالا در انبار، سفارش تامین قابل لغو نیست.',
            ]);
        }

        if ($requireFlag && ! $order->can_be_cancelled) {
            throw ValidationException::withMessages([
                'supply_order' => 'این سفارش تامین برای لغو علامت‌گذاری نشده است.',
            ]);
        }

        return DB::transaction(function () use ($order, $cancellationNotes) {
            $order->loadMissing('component');

            $component = $order->component;

            if ($component) {
                $remaining = (int) ($component->ordered_quantity ?: $component->quantity ?: 0) - $component->delivered_quantity;

                if ($remaining > 0) {
                    (new SupplierCapacityLedger)->release(
                        $component->product_id,
                        $order->supplier_id,
                        $remaining,
                    );
                }
            }

            $reservations = StockReservation::query()
                ->where('supply_order_id', $order->id)
                ->whereIn('status', [
                    StockReservationStatus::Pending->value,
                    StockReservationStatus::Reserved->value,
                ])
                ->get();

            foreach ($reservations as $reservation) {
                $outstanding = $reservation->remaining();

                if ($reservation->status === StockReservationStatus::Reserved && $outstanding > 0) {
                    WarehouseStock::query()
                        ->where('warehouse_id', $reservation->warehouse_id)
                        ->where('product_id', $reservation->product_id)
                        ->decrement('reserved', $outstanding);
                }

                $reservation->update(['status' => StockReservationStatus::Released->value]);
            }

            $order->update([
                'status' => SupplyOrderStatus::Cancelled->value,
                'can_be_cancelled' => false,
                'cancellation_notes' => $cancellationNotes ?? $order->cancellation_notes,
            ]);

            (new CreateSupplierCreditAction)->execute($order, auth('admin-api')->id());

            $order->stages()
                ->whereIn('key', [
                    SupplyOrderStageKey::WarehouseDelivery->value,
                    SupplyOrderStageKey::WarehouseApproval->value,
                ])
                ->where('status', '!=', SupplyOrderStageStatus::Done->value)
                ->update(['status' => SupplyOrderStageStatus::Rejected->value, 'rejected_at' => now()]);

            $actor = Notifier::actor();
            $recipients = Notifier::withPermission(
                'supply.officer',
                'supply.printed-officer',
                'supply.manager',
                'supply.printed-manager',
                'finance.supply-order-payment-orders.manage',
            );

            if ($order->supplier?->assigned_admin_id) {
                $recipients->push(Admin::find($order->supplier->assigned_admin_id));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::supplyOrderCancelled($order, $actor),
                $actor,
            );

            return $order->fresh();
        });
    }
}
