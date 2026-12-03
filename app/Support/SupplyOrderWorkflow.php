<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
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
        if ($order->relationLoaded('stages')) {
            return $order->stages->firstWhere('key', $key);
        }

        return $order->stages()->where('key', $key->value)->first();
    }

    public function isDone(SupplyOrder $order, SupplyOrderStageKey $key): bool
    {
        $stage = $this->stage($order, $key);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return false;
        }

        if ($key === SupplyOrderStageKey::InvoiceUpload) {
            return $order->settlement_method === 'cash' || $order->invoice_media_id !== null;
        }

        return $stage?->status === SupplyOrderStageStatus::Done;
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

    /**
     * A supply order whose parent invoice is cancelled or awaiting a finance
     * cancellation decision must not progress.
     */
    public function assertInvoiceActive(SupplyOrder $order): void
    {
        if ($order->invoice_id === null) {
            return;
        }

        $order->loadMissing('invoice.latestCancellationRequest');
        $invoice = $order->invoice;

        if ($invoice === null) {
            return;
        }

        if ($invoice->status === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages([
                'invoice' => 'سفارش مادر لغو شده است؛ امکان ادامه سفارش تامین وجود ندارد.',
            ]);
        }

        if ($invoice->hasPendingCancellationRequest()) {
            throw ValidationException::withMessages([
                'invoice' => 'درخواست لغو سفارش مادر در انتظار تایید مالی است؛ امکان ادامه سفارش تامین وجود ندارد.',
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
}
