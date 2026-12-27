<?php

namespace App\Actions\Supply;

use App\Actions\PreInvoice\SyncInvoiceDelayAction;
use App\Actions\Production\DeliverSupplyOrderAction;
use App\Actions\Production\ReleaseOrderProductionAction;
use App\Actions\Production\ResolveProductionScrapRequestAction;
use App\Enums\DelayCause;
use App\Enums\ScrapLocation;
use App\Enums\StockReservationStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Enums\WarehouseStockMovementType;
use App\Models\Admin;
use App\Models\RejectionReason;
use App\Models\Scrap;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\SupplyOrder;
use App\Models\WarehouseStock;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records the warehouse's actual receipt of a supply order. The supplier only
 * announced a promised date; stock is receipted here.
 *
 * - accepted: full delivered quantity receipted; stage done.
 * - accepted_with_issues: only the accepted quantity receipted; the missing /
 *   damaged are recorded as scraps; the order waits for a decision (buffer).
 * - rejected: nothing receipted; the full ordered quantity is recorded as
 *   missing, the order is NOT marked delivered, and the order waits for a
 *   decision (buffer).
 */
class RecordWarehouseApprovalAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(SupplyOrder $order, array $data, ?int $adminId = null): SupplyOrder
    {
        $status = SupplyOrderWarehouseStatus::from($data['status']);

        return DB::transaction(function () use ($order, $data, $adminId, $status) {
            $order->loadMissing('component');
            $component = $order->component;
            $ordered = (int) ($component?->ordered_quantity ?: $component?->quantity ?: 0);

            $delivered = $status === SupplyOrderWarehouseStatus::Rejected
                ? 0
                : (int) ($data['delivered_quantity'] ?? $ordered);

            if ($status === SupplyOrderWarehouseStatus::Rejected) {
                (new ReleaseSupplyOrderCapacityAction)->execute($order);
            } elseif ($component) {
                (new DeliverSupplyOrderAction)->execute($order, [$component->id => $delivered], $adminId);
                $order->load('component');
                $component = $order->component;
            }

            $accepted = match ($status) {
                SupplyOrderWarehouseStatus::Rejected => 0,
                SupplyOrderWarehouseStatus::Accepted => $delivered,
                default => (int) ($data['accepted_quantity'] ?? $delivered),
            };

            $damaged = $status === SupplyOrderWarehouseStatus::Accepted
                ? 0
                : (int) ($data['damaged_quantity'] ?? 0);

            $missing = match ($status) {
                SupplyOrderWarehouseStatus::Accepted => 0,
                SupplyOrderWarehouseStatus::Rejected => $ordered,
                default => (int) ($data['missing_quantity'] ?? max(0, $ordered - $accepted - $damaged)),
            };

            if ($status === SupplyOrderWarehouseStatus::Accepted && $accepted < $ordered) {
                throw ValidationException::withMessages([
                    'status' => 'در وضعیت تایید کامل، مقدار تاییدشده باید برابر مقدار سفارش باشد.',
                ]);
            }

            if ($status === SupplyOrderWarehouseStatus::AcceptedWithIssues
                && $accepted + $missing + $damaged !== $ordered) {
                throw ValidationException::withMessages([
                    'missing_quantity' => 'جمع مقدار تاییدشده، کسری و آسیب باید برابر مقدار سفارش باشد.',
                ]);
            }

            // Receipt the accepted quantity into stock and reserve it for the
            // invoice that ordered it (manual replenishment orders have no
            // invoice and stay available to everyone).
            if ($component) {
                if ($accepted > 0) {
                    $stock = WarehouseStock::firstOrCreate(
                        ['warehouse_id' => $order->warehouse_id, 'product_id' => $component->product_id],
                        ['on_hand' => 0, 'reserved' => 0],
                    );

                    $stock->increment('on_hand', $accepted);

                    StockMovement::create([
                        'warehouse_id' => $order->warehouse_id,
                        'product_id' => $component->product_id,
                        'type' => WarehouseStockMovementType::Receipt->value,
                        'quantity' => $accepted,
                        'reference_type' => SupplyOrder::class,
                        'reference_id' => $order->id,
                        'created_by' => $adminId,
                    ]);
                }

                if ($order->invoice_id !== null) {
                    $reservation = StockReservation::query()
                        ->where('supply_order_id', $order->id)
                        ->where('status', StockReservationStatus::Pending->value)
                        ->first();

                    if ($accepted > 0) {
                        $stock->increment('reserved', $accepted);

                        if ($reservation) {
                            $reservation->update([
                                'quantity' => $accepted,
                                'status' => StockReservationStatus::Reserved->value,
                            ]);
                        } else {
                            StockReservation::create([
                                'warehouse_id' => $order->warehouse_id,
                                'product_id' => $component->product_id,
                                'invoice_id' => $order->invoice_id,
                                'invoice_item_component_id' => $component->id,
                                'supply_order_id' => $order->id,
                                'quantity' => $accepted,
                                'status' => StockReservationStatus::Reserved->value,
                            ]);
                        }
                    } elseif ($reservation) {
                        $reservation->update(['status' => StockReservationStatus::Released->value]);
                    }
                }
            }

            // Record missing / damaged as scraps (source = supply_order).
            if ($component) {
                foreach ([['missing', $missing], ['scrap', $damaged]] as [$type, $qty]) {
                    if ($qty > 0) {
                        $order->scraps()->create([
                            'product_id' => $component->product_id,
                            'quantity' => $qty,
                            'type' => $type,
                            'location' => ScrapLocation::WarehouseReceipt->value,
                            'reason' => $data['notes'] ?? null,
                            'created_by' => $adminId,
                        ]);
                    }
                }
            }

            $hasIssue = $status !== SupplyOrderWarehouseStatus::Accepted;

            if ($hasIssue) {
                (new RecordOperationDecisionEventAction)->execute(
                    $order,
                    DelayCause::Supply,
                    $missing + $damaged,
                    $order->invoice_id,
                );
            }

            $order->update([
                'warehouse_status' => $status->value,
                'accepted_quantity' => $accepted,
                'missing_quantity' => $missing,
                'damaged_quantity' => $damaged,
                'warehouse_approved_by' => $adminId,
                'warehouse_approved_at' => now(),
                'decide_after' => $hasIssue
                    ? now()->addDays((int) config('production.warehouse_buffer_days', 1))
                    : null,
                'is_delayed' => $hasIssue ? true : $order->is_delayed,
            ]);

            if ($status === SupplyOrderWarehouseStatus::Rejected) {
                $reason = RejectionReason::find($data['rejection_reason_id'] ?? null);

                $order->rejections()->create([
                    'stage_key' => SupplyOrderStageKey::WarehouseApproval->value,
                    'stage_status' => SupplyOrderStageStatus::InProgress->value,
                    'rejection_reason_id' => $data['rejection_reason_id'] ?? null,
                    'rejection_reason_title' => $reason?->title,
                    'notes' => $data['notes'] ?? null,
                    'rejected_by' => $adminId,
                ]);
            }

            $order->stages()
                ->where('key', SupplyOrderStageKey::WarehouseDelivery->value)
                ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

            // The warehouse has recorded the receipt. Even with issues the stage
            // is done; the discrepancy is surfaced as a badge on the order.
            $order->stages()
                ->where('key', SupplyOrderStageKey::WarehouseApproval->value)
                ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

            // Release the blocked production units now, at the shortfall, so the
            // freed capacity is visible before the operation decision. The
            // delayed batch is reserved again later on the chosen shift.
            if ($hasIssue && $order->invoice_id !== null) {
                (new ReleaseOrderProductionAction)->execute($order);
            }

            $order->syncInvoiceUploadStage();
            $order->syncFinalSettlementStage();

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $statusValue = $status->value;

            $order->loadMissing('invoice.lead.admin', 'invoice.creator');
            $salesRecipients = collect([$order->invoice?->lead?->admin ?? $order->invoice?->creator])
                ->merge(Notifier::withPermission('sales.leads.super-negotiator'));

            Notifier::toAdmins(
                $salesRecipients,
                NotificationCatalog::supplyOrderWarehouseApproved($order, $statusValue, $actor),
                $actor,
            );

            Notifier::toAdmins(
                Notifier::withPermission(
                    'supply.officer',
                    'supply.printed-officer',
                    'supply.manager',
                    'supply.printed-manager',
                    'operation-decisions.manage',
                ),
                NotificationCatalog::warehouseApprovalRecorded($order, $statusValue, $actor),
                $actor,
            );

            if ($status === SupplyOrderWarehouseStatus::Rejected && $order->invoice_id !== null) {
                (new SyncInvoiceDelayAction)->execute($order->invoice);
            }

            $scrap = Scrap::query()->where('supply_order_id', $order->id)->first();

            if ($scrap?->production_scrap_request_id) {
                (new ResolveProductionScrapRequestAction)->execute(
                    $scrap->scrapRequest()->first(),
                    $adminId,
                );
            }

            return $order->fresh();
        });
    }
}
