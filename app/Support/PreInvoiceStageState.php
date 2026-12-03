<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\PreInvoiceStageKey;
use App\Models\Invoice;

/**
 * Derives the detailed per-stage state for the five pre-invoice checklist steps
 * (created, sla, payment, finance, settlement). The same rules feed the API
 * payload and the frontend button gating, so the UI and backend cannot drift.
 *
 * The payment step is percentage-driven:
 *   no payment          -> pending
 *   0% paid             -> awaiting_receipt_upload
 *   0% < paid < 70%     -> awaiting_upload_completion
 *   >= 70%              -> done
 *
 * The finance step waits for finance once the paid share reaches the threshold:
 *   >= 70% not approved -> awaiting_finance_approval
 *   approved            -> done
 *
 * The settlement step tracks the remaining payable amount (100% collection):
 *   cancelled           -> cancelled (never awaiting settlement)
 *   remaining = 0       -> done
 *   remaining > 0       -> pending (add_payment once the invoice is converted)
 */
class PreInvoiceStageState
{
    /** @var array<int, PreInvoiceStageKey> */
    public const ORDER = [
        PreInvoiceStageKey::Created,
        PreInvoiceStageKey::Sla,
        PreInvoiceStageKey::Payment,
        PreInvoiceStageKey::Finance,
        PreInvoiceStageKey::Settlement,
    ];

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
    public static function for(Invoice $invoice, PreInvoiceStageKey $key): array
    {
        return match ($key) {
            PreInvoiceStageKey::Created => self::created($invoice),
            PreInvoiceStageKey::Sla => self::sla($invoice),
            PreInvoiceStageKey::Payment => self::payment($invoice),
            PreInvoiceStageKey::Finance => self::finance($invoice),
            PreInvoiceStageKey::Settlement => self::settlement($invoice),
        };
    }

    private static function created(Invoice $invoice): array
    {
        return self::state('done', 'انجام شده', 'view_document', 'مشاهده');
    }

    private static function sla(Invoice $invoice): array
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            return self::state('rejected', 'لغو شده', blocked: 'سفارش لغو شده است.');
        }

        if ($invoice->sla_media_id !== null || $invoice->customer_approved) {
            return self::state('done', 'انجام شده', 'view_sla', 'مشاهده');
        }

        return self::state('pending', 'در انتظار تایید مشتری', 'upload_sla', 'بارگذاری SLA');
    }

    private static function payment(Invoice $invoice): array
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            return self::state('rejected', 'لغو شده', blocked: 'سفارش لغو شده است.');
        }

        if (self::paidPercent($invoice) >= self::thresholdPercent()) {
            return self::state('done', 'انجام شده', 'view_payment', 'مشاهده');
        }

        if (! $invoice->hasRegisteredPayment()) {
            if ($invoice->hasRejectedPayment()) {
                return self::state(
                    'payment_rejected',
                    'پرداخت رد شده',
                    'add_payment',
                    'ثبت پرداخت جدید',
                    blocked: 'پرداخت قبلی توسط مالی رد شده است؛ باید پرداخت جدید ثبت شود.',
                );
            }

            return self::state('pending', 'در انتظار پرداخت', 'add_payment', 'ثبت پرداخت');
        }

        $registered = self::registeredPercent($invoice);

        if ($registered >= self::thresholdPercent()) {
            return self::state('awaiting_finance_approval', 'در انتظار تایید مالی', 'view_payment', 'مشاهده', canAct: false);
        }

        if ($registered > 0) {
            return self::state('awaiting_upload_completion', 'در انتظار تکمیل بارگذاری', 'add_payment', 'ثبت پرداخت', canAct: true);
        }

        return self::state('awaiting_receipt_upload', 'در انتظار بارگذاری', 'add_payment', 'ثبت پرداخت', canAct: false);
    }

    private static function finance(Invoice $invoice): array
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            return self::state('rejected', 'لغو شده', blocked: 'سفارش لغو شده است.');
        }

        if ($invoice->status?->isInvoice()) {
            return self::state('done', 'انجام شده', 'view_document', 'مشاهده');
        }

        if (self::registeredPercent($invoice) >= self::thresholdPercent()) {
            return self::state('awaiting_finance_approval', 'در انتظار تایید مالی', 'view_document', 'مشاهده', canAct: false);
        }

        return self::state('pending', 'در انتظار پرداخت', 'view_document', 'مشاهده', blocked: 'پرداخت به حد نصاب نرسیده است.', canAct: false);
    }

    /**
     * Settlement is the 100% collection step. It is done when nothing is left to
     * pay; otherwise it can collect the remainder once the invoice is converted.
     * A cancelled order is never "awaiting settlement" — it shows a cancelled row.
     */
    private static function settlement(Invoice $invoice): array
    {
        if ($invoice->status === InvoiceStatus::Cancelled) {
            return self::state('cancelled', 'لغو شده', blocked: 'سفارش لغو شده است.');
        }

        if ($invoice->remainingPayableAmount() <= 0) {
            return self::state('done', 'تسویه شده');
        }

        if (! $invoice->status?->isInvoice()) {
            return self::state('pending', 'در انتظار تسویه', blocked: 'پس از تایید مالی');
        }

        return self::state('pending', 'در انتظار تسویه', 'add_payment', 'ثبت پرداخت');
    }

    private static function paidPercent(Invoice $invoice): float
    {
        return $invoice->conversionPaidPercent();
    }

    private static function registeredPercent(Invoice $invoice): float
    {
        $base = $invoice->conversionBaseAmount();

        return $base > 0 ? round($invoice->registeredPaymentAmount() / $base * 100, 2) : 0.0;
    }

    private static function thresholdPercent(): float
    {
        return round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2);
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
            'can_act' => $canAct ?? ($nextAction !== null),
            'blocked_reason' => $blocked,
        ];
    }
}
