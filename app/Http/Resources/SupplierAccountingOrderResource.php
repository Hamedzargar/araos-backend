<?php

namespace App\Http\Resources;

use App\Enums\SupplyOrderPaymentOrderStatus;
use App\Enums\SupplyOrderStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierAccountingOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->resource;
        $paymentOrders = $order->relationLoaded('paymentOrders') ? $order->paymentOrders : collect();
        $paymentRequest = $order->relationLoaded('latestRequest') ? $order->latestRequest : null;

        $invoiceAmount = $order->effectiveInvoiceAmount();
        $requestedAmount = $order->effectiveRequestedAmount();
        $paidAmount = (float) $paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Paid)
            ->sum('amount');
        $paidMoneyAmount = (float) $paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Paid)
            ->whereNull('supplier_credit_id')
            ->sum('amount');
        $remainingAmount = max(0, $requestedAmount - $paidAmount);
        $overpaidAmount = max(0, $paidMoneyAmount - $invoiceAmount);
        $isOverdue = $this->isOverdue($paymentOrders);
        $status = $this->status($order, $remainingAmount, $overpaidAmount, $isOverdue);

        return [
            'id' => $order->id,
            'parent_supply_order_id' => $order->parent_supply_order_id,
            'is_complementary' => $order->parent_supply_order_id !== null,
            'product' => $order->component?->product ? [
                'id' => $order->component->product->id,
                'name' => $order->component->product->displayName(),
                'sku' => $order->component->product->sku,
            ] : null,
            'invoice_amount' => $invoiceAmount,
            'requested_amount' => $requestedAmount,
            'paid_amount' => $paidAmount,
            'paid_money_amount' => $paidMoneyAmount,
            'remaining_amount' => $remainingAmount,
            'overpaid_amount' => $overpaidAmount,
            'status' => $status,
            'status_label' => $this->statusLabel($status),
            'settlement_method' => $order->settlement_method,
            'supply_order_status' => $order->status?->value,
            'supply_order_status_label' => $order->status?->label(),
            'is_overdue' => $isOverdue,
            'due_date' => $this->nextDueDate($paymentOrders),
            'payment_request' => $paymentRequest ? [
                'id' => $paymentRequest->id,
                'status' => $paymentRequest->status?->value,
                'status_label' => $paymentRequest->status?->label(),
                'document_amount' => $paymentRequest->document_amount !== null ? (float) $paymentRequest->document_amount : null,
                'requested_amount' => $paymentRequest->requested_amount !== null ? (float) $paymentRequest->requested_amount : null,
                'system_amount' => $paymentRequest->system_amount !== null ? (float) $paymentRequest->system_amount : null,
            ] : null,
            'payment_orders' => SupplyOrderPaymentOrderResource::collection($paymentOrders),
            'created_at' => JalaliDate::toJalaliDateTime($order->created_at),
        ];
    }

    protected function status($order, float $remainingAmount, float $overpaidAmount, bool $isOverdue): string
    {
        if ($order->status === SupplyOrderStatus::Cancelled) {
            return 'cancelled';
        }

        if ($overpaidAmount > 0) {
            return 'overpaid';
        }

        if ($remainingAmount <= 0) {
            return 'settled';
        }

        return $isOverdue ? 'overdue' : 'with_balance';
    }

    protected function statusLabel(string $status): string
    {
        return match ($status) {
            'settled' => 'تسویه شده',
            'overpaid' => 'اضافه پرداخت',
            'overdue' => 'سررسید شده',
            'with_balance' => 'مانده‌دار',
            'cancelled' => 'لغو شده',
            default => 'نامشخص',
        };
    }

    protected function isOverdue($paymentOrders): bool
    {
        $today = now()->toDateString();

        return $paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Pending)
            ->contains(fn ($paymentOrder) => $paymentOrder->due_date !== null
                && $paymentOrder->due_date->toDateString() < $today);
    }

    protected function nextDueDate($paymentOrders): ?string
    {
        $next = $paymentOrders
            ->where('status', SupplyOrderPaymentOrderStatus::Pending)
            ->map(fn ($paymentOrder) => $paymentOrder->due_date)
            ->filter()
            ->sort()
            ->first();

        return $next ? JalaliDate::toJalaliDate($next) : null;
    }
}
