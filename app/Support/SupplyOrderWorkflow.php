<?php

namespace App\Support;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\InvoiceItemComponent;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderStage;
use Illuminate\Validation\ValidationException;

/**
 * Linear supply-order lifecycle:
 *
 *   buying → warehouse_delivery → warehouse_approval → invoice_upload → final_settlement
 *
 * Every action checks the current stage so the frontend cannot skip steps.
 */
class SupplyOrderWorkflow
{
    /** @var array<int, SupplyOrderStageKey> */
    public const ORDER = [
        SupplyOrderStageKey::Buying,
        SupplyOrderStageKey::WarehouseDelivery,
        SupplyOrderStageKey::WarehouseApproval,
        SupplyOrderStageKey::InvoiceUpload,
        SupplyOrderStageKey::FinalSettlement,
    ];

    public function stage(SupplyOrder $order, SupplyOrderStageKey $key): ?SupplyOrderStage
    {
        return $order->stages()->where('key', $key->value)->first();
    }

    public function isDone(SupplyOrder $order, SupplyOrderStageKey $key): bool
    {
        return $this->stage($order, $key)?->status === SupplyOrderStageStatus::Done;
    }

    public function current(SupplyOrder $order): ?SupplyOrderStageKey
    {
        foreach (self::ORDER as $key) {
            if (! $this->isDone($order, $key)) {
                return $key;
            }
        }

        return null;
    }

    public function assertCurrent(SupplyOrder $order, SupplyOrderStageKey $key): void
    {
        if ($this->current($order) !== $key) {
            throw ValidationException::withMessages([
                'stage' => 'فقط مرحله جاری قابل تغییر است.',
            ]);
        }
    }

    public function assertPreviousDone(SupplyOrder $order, SupplyOrderStageKey $key): void
    {
        $index = array_search($key, self::ORDER, true);

        if ($index === false || $index === 0) {
            return;
        }

        $previous = self::ORDER[$index - 1];

        if (! $this->isDone($order, $previous)) {
            throw ValidationException::withMessages([
                'stage' => "ابتدا مرحله «{$previous->label()}» باید تکمیل شود.",
            ]);
        }
    }

    public function assertStageDone(SupplyOrder $order, SupplyOrderStageKey $key): void
    {
        if (! $this->isDone($order, $key)) {
            throw ValidationException::withMessages([
                'stage' => "ابتدا مرحله «{$key->label()}» باید تکمیل شود.",
            ]);
        }
    }

    public function assertBuyingComplete(SupplyOrder $order): void
    {
        if (! $this->isDone($order, SupplyOrderStageKey::Buying)) {
            throw ValidationException::withMessages([
                'stage' => 'ابتدا مرحله خرید کالا باید تکمیل شود.',
            ]);
        }
    }

    public function assertDesignApproved(SupplyOrder $order, InvoiceItemComponent $component): void
    {
        if (! $component->requiresDesignSync()) {
            return;
        }

        if ($component->firstTouch() === 'supply') {
            return;
        }

        $snapshot = $order->designSnapshot;

        if (! $snapshot) {
            throw ValidationException::withMessages([
                'design' => 'نسخه طراحی برای این سفارش ثبت نشده است.',
            ]);
        }

        $part = $snapshot->parts()->where('component_id', $component->id)->first();

        if (! $part || $part->approved_at === null) {
            throw ValidationException::withMessages([
                'design' => 'فایل‌های طراحی این کالا هنوز توسط تیم طراحی تایید نشده است.',
            ]);
        }
    }

    public function assertSupplierDesignApproved(SupplyOrder $order, InvoiceItemComponent $component): void
    {
        if (! $component->requiresDesignSync()) {
            return;
        }

        if ($component->supplier_design_approved !== true) {
            throw ValidationException::withMessages([
                'design' => 'ابتدا تامین‌کننده باید فایل‌های طراحی را تایید کند.',
            ]);
        }
    }

    public function assertFeasibilityApproved(SupplyOrder $order): void
    {
        $order->loadMissing('component');

        if (! $order->component?->supplier_approved) {
            throw ValidationException::withMessages([
                'component' => 'ابتدا امکان خرید کالا باید توسط تامین‌کننده تایید شود.',
            ]);
        }
    }

    public function assertFinanceApproved(SupplyOrder $order): void
    {
        if ($order->requires_finance_approval === false) {
            return;
        }

        if ($order->finance_status !== SupplyOrderFinanceStatus::Approved) {
            throw ValidationException::withMessages([
                'finance' => 'ابتدا باید تایید مالی انجام شود.',
            ]);
        }
    }
}
