<?php

namespace App\Support;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStageKey;
use App\Enums\SupplyOrderStageStatus;
use App\Enums\SupplyOrderWarehouseStatus;
use App\Models\SupplyOrder;
use App\Models\SupplyOrderPaymentOrder;
use App\Models\SupplyOrderStage;

/**
 * Derives the specific per-stage state and the single next action the
 * frontend is allowed to perform. The backend uses the same rules to gate
 * every action, so the UI and API cannot drift.
 */
class SupplyOrderStageState
{
    /**
     * @return array{
     *     state: string,
     *     state_label: string,
     *     next_action: string|null,
     *     next_action_label: string|null,
     *     can_act: bool,
     *     blocked_reason: string|null
     * }
     */
    public static function for(SupplyOrder $order, SupplyOrderStageKey $key): array
    {
        return match ($key) {
            SupplyOrderStageKey::Buying => self::buying($order),
            SupplyOrderStageKey::WarehouseDelivery => self::warehouseDelivery($order),
            SupplyOrderStageKey::WarehouseApproval => self::warehouseApproval($order),
            SupplyOrderStageKey::InvoiceUpload => self::invoiceUpload($order),
            SupplyOrderStageKey::FinalSettlement => self::finalSettlement($order),
        };
    }

    private static function buying(SupplyOrder $order): array
    {
        $stage = self::stage($order, SupplyOrderStageKey::Buying);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return self::state('rejected', 'رد شده', blocked: 'سفارش در مرحله خرید رد شده است.');
        }

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return self::state('done', 'انجام شده');
        }

        $order->loadMissing(['component', 'latestRequest.paymentOrders']);

        if ($stage?->status === SupplyOrderStageStatus::Pending && $order->latestRequest === null) {
            return self::state('pending', 'در انتظار پذیرش', 'accept', 'پذیرش سفارش');
        }

        $component = $order->component;

        if ($component) {
            if ($component->requiresDesignSync()) {
                if ($component->firstTouch() === 'design' && $component->approved_at === null) {
                    return self::state('awaiting_design', 'در انتظار تایید طراحی', blocked: 'فایل طراحی هنوز توسط تیم طراحی تایید نشده است.');
                }

                if ($component->supplier_design_approved !== true) {
                    return self::state('awaiting_supplier_design', 'در انتظار تایید طراحی توسط تامین‌کننده', 'approve_design', 'تایید طراحی');
                }
            }

            if ($component->supplier_approved !== true) {
                return self::state('awaiting_feasibility', 'در انتظار تایید امکان‌سنجی', 'approve_feasibility', 'تایید امکان‌سنجی');
            }
        }

        if ($order->requires_finance_approval === null) {
            return self::state('awaiting_finance_requirement', 'در انتظار تعیین نیاز مالی', 'set_finance_requirement', 'تعیین نیاز مالی');
        }

        if ($order->requires_finance_approval === false) {
            return self::state('ready_to_complete', 'آماده تکمیل', 'complete_buying', 'تکمیل خرید');
        }

        $request = $order->latestRequest;

        if ($request === null) {
            return self::state('awaiting_payment_request', 'در انتظار درخواست پرداخت', 'create_payment_request', 'ایجاد درخواست پرداخت');
        }

        $firstPaymentOrder = $order->firstPaymentOrder();

        if ($firstPaymentOrder === null) {
            return self::state('awaiting_finance_approval', 'در انتظار تایید مالی', 'create_payment_order', 'ایجاد دستور پرداخت');
        }

        if ($firstPaymentOrder->status === SupplyOrderPaymentOrderStatus::Cancelled) {
            return self::state('awaiting_finance_approval', 'در انتظار تایید مالی', 'create_payment_order', 'ایجاد دستور پرداخت');
        }

        if ($firstPaymentOrder->status !== SupplyOrderPaymentOrderStatus::Paid) {
            return self::state('awaiting_payment', 'در انتظار پرداخت', 'pay_payment_order', 'پرداخت دستور پرداخت', canAct: false);
        }

        if ($firstPaymentOrder->supplier_approved_at === null) {
            return self::state('awaiting_supplier_approval', 'در انتظار تایید تامین‌کننده', 'approve_payment', 'تایید پرداخت توسط تامین‌کننده', canAct: false);
        }

        return self::state('ready_to_complete', 'آماده تکمیل', 'complete_buying', 'تکمیل خرید');
    }

    private static function warehouseDelivery(SupplyOrder $order): array
    {
        $stage = self::stage($order, SupplyOrderStageKey::WarehouseDelivery);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return self::state('rejected', 'رد شده', blocked: 'سفارش در مرحله تحویل رد شده است.');
        }

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return self::state('done', 'انجام شده');
        }

        if ($order->promised_delivery_date === null) {
            return self::state('awaiting_delivery_date', 'در انتظار اعلام تاریخ تحویل', 'set_delivery_date', 'اعلام تاریخ تحویل');
        }

        return self::state('awaiting_warehouse_receipt', 'در انتظار تحویل به انبار', 'warehouse_approve', 'ثبت تحویل انبار', canAct: false);
    }

    private static function warehouseApproval(SupplyOrder $order): array
    {
        $stage = self::stage($order, SupplyOrderStageKey::WarehouseApproval);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return self::state('rejected', 'رد شده', blocked: 'سفارش در مرحله تایید انبار رد شده است.');
        }

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return self::state('done', 'انجام شده');
        }

        if ($order->warehouse_status === null) {
            return self::state('awaiting_warehouse_receipt', 'در انتظار ثبت تحویل انبار', 'warehouse_approve', 'ثبت تحویل انبار');
        }

        if ($order->warehouse_status === SupplyOrderWarehouseStatus::Accepted) {
            return self::state('ready_to_complete', 'آماده تکمیل', 'complete_warehouse_approval', 'تکمیل تایید انبار');
        }

        return self::state('awaiting_decision', 'در انتظار تصمیم مغایرت', 'decide_issue', 'تعیین تکلیف مغایرت');
    }

    private static function invoiceUpload(SupplyOrder $order): array
    {
        $stage = self::stage($order, SupplyOrderStageKey::InvoiceUpload);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return self::state('rejected', 'رد شده', blocked: 'سفارش در مرحله بارگذاری فاکتور رد شده است.');
        }

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return self::state('done', 'انجام شده');
        }

        if ($order->settlement_method === 'cash') {
            return self::state('done', 'انجام شده');
        }

        if ($order->invoice_media_id === null) {
            return self::state('awaiting_invoice_upload', 'در انتظار بارگذاری فاکتور', 'upload_invoice', 'بارگذاری فاکتور');
        }

        if ($order->settlement_method === 'credit' && $order->supplier_invoice_approved_at === null) {
            return self::state('awaiting_supplier_approval', 'در انتظار تایید فاکتور توسط تامین‌کننده', 'approve_invoice', 'تایید فاکتور توسط تامین‌کننده');
        }

        return self::state('ready_to_complete', 'آماده تکمیل', 'complete_invoice_upload', 'تکمیل بارگذاری فاکتور');
    }

    private static function finalSettlement(SupplyOrder $order): array
    {
        $stage = self::stage($order, SupplyOrderStageKey::FinalSettlement);

        if ($stage?->status === SupplyOrderStageStatus::Rejected) {
            return self::state('rejected', 'رد شده', blocked: 'سفارش در مرحله تسویه نهایی رد شده است.');
        }

        if ($stage?->status === SupplyOrderStageStatus::Done) {
            return self::state('done', 'انجام شده');
        }

        $order->loadMissing(['latestRequest.paymentOrders']);

        $orders = $order->latestRequest?->paymentOrders ?? collect();
        $active = $orders->where('status', '!=', SupplyOrderPaymentOrderStatus::Cancelled);

        if ($active->isEmpty()) {
            return self::state('awaiting_payment_order', 'در انتظار دستور پرداخت', 'add_payment_order', 'افزودن دستور پرداخت');
        }

        if ($active->contains(fn (SupplyOrderPaymentOrder $paymentOrder) => $paymentOrder->status !== SupplyOrderPaymentOrderStatus::Paid)) {
            return self::state('awaiting_payment', 'در انتظار پرداخت', 'pay_payment_order', 'پرداخت دستور پرداخت');
        }

        if ($active->contains(fn (SupplyOrderPaymentOrder $paymentOrder) => $paymentOrder->supplier_approved_at === null)) {
            return self::state('awaiting_supplier_approval', 'در انتظار تایید تامین‌کننده', 'approve_payment', 'تایید پرداخت توسط تامین‌کننده');
        }

        $requested = $order->requestedAmount() ?? $order->documentAmount();

        if ($requested !== null && (float) $active->sum('amount') < $requested) {
            return self::state('awaiting_payment_order', 'در انتظار دستور پرداخت', 'add_payment_order', 'افزودن دستور پرداخت');
        }

        return self::state('done', 'انجام شده');
    }

    private static function stage(SupplyOrder $order, SupplyOrderStageKey $key): ?SupplyOrderStage
    {
        if ($order->relationLoaded('stages')) {
            return $order->stages->firstWhere('key', $key);
        }

        return $order->stages()->where('key', $key->value)->first();
    }

    /**
     * @return array{
     *     state: string,
     *     state_label: string,
     *     next_action: string|null,
     *     next_action_label: string|null,
     *     can_act: bool,
     *     blocked_reason: string|null
     * }
     */
    private static function state(
        string $state,
        string $label,
        ?string $nextAction = null,
        ?string $nextActionLabel = null,
        ?string $blocked = null,
        ?bool $canAct = null,
    ): array {
        return [
            'state' => $state,
            'state_label' => $label,
            'next_action' => $nextAction,
            'next_action_label' => $nextActionLabel,
            'can_act' => $canAct ?? $nextAction !== null,
            'blocked_reason' => $blocked,
        ];
    }
}
