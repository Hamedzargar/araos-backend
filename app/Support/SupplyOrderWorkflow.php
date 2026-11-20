<?php

namespace App\Support;

use App\Enums\SupplyOrderFinanceStatus;
use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Models\InvoiceItemComponent;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderStage;
use Illuminate\Validation\ValidationException;

/**
 * Linear supply-order lifecycle:
 *
 *   buying -> warehouse_delivery -> warehouse_approval -> invoice_upload -> final_settlement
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
        if ($key === SupplyOrderStageKey::InvoiceUpload && $order->settlement_method === 'cash') {
            return true;
        }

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
                'stage' => 'این مرحله در حال حاضر فعال نیست.',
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
                'stage' => "مرحله قبل «{$previous->label()}» هنوز تکمیل نشده است.",
            ]);
        }
    }

    public function assertStageDone(SupplyOrder $order, SupplyOrderStageKey $key): void
    {
        if (! $this->isDone($order, $key)) {
            throw ValidationException::withMessages([
                'stage' => "مرحله «{$key->label()}» هنوز تکمیل نشده است.",
            ]);
        }
    }

    public function assertBuyingComplete(SupplyOrder $order): void
    {
        if (! $this->isDone($order, SupplyOrderStageKey::Buying)) {
            throw ValidationException::withMessages([
                'stage' => 'مرحله خرید هنوز تکمیل نشده است.',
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
                'design' => 'فایل طراحی برای این سفارش ثبت نشده است.',
            ]);
        }

        $part = $snapshot->parts()->where('component_id', $component->id)->first();

        if (! $part || $part->approved_at === null) {
            throw ValidationException::withMessages([
                'design' => 'فایل طراحی هنوز توسط تیم طراحی تایید نشده است.',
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
                'design' => 'تایید طراحی توسط تامین‌کننده ثبت نشده است.',
            ]);
        }
    }

    public function assertFeasibilityApproved(SupplyOrder $order): void
    {
        $order->loadMissing('component');

        if (! $order->component?->supplier_approved) {
            throw ValidationException::withMessages([
                'component' => 'تایید امکان‌سنجی توسط تامین‌کننده ثبت نشده است.',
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
                'finance' => 'تایید مالی سفارش ثبت نشده است.',
            ]);
        }
    }

    /**
     * Cash orders: the first payment order must be paid and approved by the
     * supplier before the buying stage can complete.
     */
    public function assertPaymentApproved(SupplyOrder $order): void
    {
        if ($order->requires_finance_approval !== true) {
            return;
        }

        $paymentOrder = $order->firstPaymentOrder();

        if ($paymentOrder === null) {
            throw ValidationException::withMessages([
                'payment_order' => 'دستور پرداخت هنوز ایجاد نشده است.',
            ]);
        }

        if ($paymentOrder->status !== SupplyOrderPaymentOrderStatus::Paid) {
            throw ValidationException::withMessages([
                'payment_order' => 'دستور پرداخت باید ابتدا پرداخت شده باشد.',
            ]);
        }

        if ($paymentOrder->supplier_approved_at === null) {
            throw ValidationException::withMessages([
                'payment_order' => 'دستور پرداخت باید توسط تامین‌کننده تایید شده باشد.',
            ]);
        }
    }

    /**
     * Credit orders: the uploaded invoice must be approved by the supplier
     * before the invoice upload stage can complete.
     */
    public function assertInvoiceApproved(SupplyOrder $order): void
    {
        if ($order->settlement_method !== 'credit') {
            return;
        }

        if ($order->supplier_invoice_approved_at === null) {
            throw ValidationException::withMessages([
                'invoice' => 'فاکتور باید توسط تامین‌کننده تایید شده باشد.',
            ]);
        }
    }
}
