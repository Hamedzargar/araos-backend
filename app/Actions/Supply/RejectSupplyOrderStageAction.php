<?php

namespace App\Actions\Supply;

use App\Actions\PreInvoice\SyncInvoiceDelayAction;
use App\Actions\Production\ReleaseOrderProductionAction;
use App\Actions\SupplierAccounting\AdjustRejectedComplementaryOrderFinanceAction;
use App\Enums\DelayCause;
use App\Enums\ScrapLocation;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\RejectionReason;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderRejection;
use App\Support\SupplyOrderWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The supplier rejects stage 1 (`buying`) or stage 2 (`warehouse_delivery`).
 *
 * This is a supply shortfall, not a cancellation: it uses the same pattern as
 * the warehouse missing/scrap flow. The full ordered quantity is recorded as
 * missing, the order is flagged delayed, production is released, and a pending
 * operation decision is created so the operations team can decide the supply
 * (same / new supplier).
 */
class RejectSupplyOrderStageAction
{
    public function execute(
        SupplyOrder $order,
        SupplyOrderStageKey $stage,
        int $reasonId,
        ?string $notes = null,
        ?int $adminId = null,
    ): SupplyOrderRejection {
        if (! in_array($stage, [SupplyOrderStageKey::Buying, SupplyOrderStageKey::WarehouseDelivery], true)) {
            throw ValidationException::withMessages([
                'stage' => 'رد مرحله فقط برای مرحله خرید و تحویل به انبار مجاز است.',
            ]);
        }

        if ($order->status === SupplyOrderStatus::Cancelled) {
            $rejection = $order->rejections()->latest('id')->first();

            if ($rejection) {
                return $rejection;
            }

            throw ValidationException::withMessages([
                'supply_order' => 'این سفارش تامین قبلاً لغو شده است.',
            ]);
        }

        if ($order->warehouse_status !== null || $order->status === SupplyOrderStatus::Delivered) {
            throw ValidationException::withMessages([
                'supply_order' => 'پس از دریافت کالا در انبار، سفارش تامین قابل رد نیست.',
            ]);
        }

        $workflow = new SupplyOrderWorkflow;

        if ($workflow->current($order) !== $stage) {
            throw ValidationException::withMessages([
                'stage' => 'فقط مرحله جاری قابل رد است.',
            ]);
        }

        $stageRow = $order->stages()->where('key', $stage->value)->first();

        if ($stageRow?->status === SupplyOrderStageStatus::Done) {
            throw ValidationException::withMessages([
                'stage' => 'مرحله انجام‌شده قابل رد نیست.',
            ]);
        }

        $reason = RejectionReason::find($reasonId);

        if (! $reason || $reason->context !== 'supply_order') {
            throw ValidationException::withMessages([
                'rejection_reason_id' => 'دلیل رد باید از نوع سفارش تامین باشد.',
            ]);
        }

        return DB::transaction(function () use ($order, $stage, $reason, $reasonId, $notes, $adminId) {
            $previousStatus = $order->stages()
                ->where('key', $stage->value)
                ->value('status') ?? SupplyOrderStageStatus::Pending->value;

            $order->stages()
                ->where('key', $stage->value)
                ->update([
                    'status' => SupplyOrderStageStatus::Rejected->value,
                    'rejected_at' => now(),
                ]);

            (new ReleaseSupplyOrderCapacityAction)->execute($order);

            $rejection = $order->rejections()->create([
                'stage_key' => $stage->value,
                'stage_status' => $previousStatus,
                'rejection_reason_id' => $reasonId,
                'rejection_reason_title' => $reason->title,
                'notes' => $notes,
                'rejected_by' => $adminId,
            ]);

            $order->loadMissing('component');
            $component = $order->component;
            $ordered = (int) ($component?->ordered_quantity ?: $component?->quantity ?: 0);

            if ($component && $ordered > 0) {
                $order->scraps()->create([
                    'product_id' => $component->product_id,
                    'quantity' => $ordered,
                    'type' => 'missing',
                    'location' => ScrapLocation::WarehouseDelivery->value,
                    'reason' => $notes,
                    'created_by' => $adminId,
                ]);
            }

            (new RecordOperationDecisionEventAction)->execute(
                $order,
                DelayCause::Supply,
                $ordered,
                $order->invoice_id,
            );

            $order->update([
                'warehouse_status' => SupplyOrderWarehouseStatus::Rejected->value,
                'accepted_quantity' => 0,
                'missing_quantity' => $ordered,
                'damaged_quantity' => 0,
                'warehouse_approved_by' => $adminId,
                'warehouse_approved_at' => now(),
                'decide_after' => now()->addDays((int) config('production.warehouse_buffer_days', 1)),
                'is_delayed' => true,
            ]);

            (new AdjustRejectedComplementaryOrderFinanceAction)->execute($order, $adminId);

            $order->stages()
                ->where('key', SupplyOrderStageKey::WarehouseApproval->value)
                ->update(['status' => SupplyOrderStageStatus::Done->value, 'completed_at' => now()]);

            if ($order->invoice_id !== null) {
                (new ReleaseOrderProductionAction)->execute($order);
                (new SyncInvoiceDelayAction)->execute($order->invoice);
            }

            return $rejection;
        });
    }
}
