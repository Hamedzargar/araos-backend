<?php

namespace App\Enums;

enum SupplyOrderFinanceStatus: string
{
    case PendingRequirement = 'pending_requirement';
    case PendingPaymentRequest = 'pending_payment_request';
    case PendingFinance = 'pending_finance';
    case PendingPaymentOrders = 'pending_payment_orders';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PendingRequirement => 'در انتظار تعیین وضعیت مالی',
            self::PendingPaymentRequest => 'در انتظار درخواست پرداخت',
            self::PendingFinance => 'در انتظار تایید مالی',
            self::PendingPaymentOrders => 'در انتظار دستور پرداخت',
            self::Approved => 'تایید مالی شده',
            self::Rejected => 'رد شده',
        };
    }
}
