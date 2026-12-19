<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinanceCustomerDebtDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $invoices = $this->relationLoaded('invoices') ? $this->invoices : collect();
        $payments = $invoices->flatMap(fn ($invoice) => $invoice->relationLoaded('payments') ? $invoice->payments : collect());

        $totalDebt = $invoices->sum(fn ($invoice) => $invoice->customerDebtAmount());
        $lastPayment = $payments
            ->filter(fn ($payment) => $payment->status?->value === 'paid' && $payment->paid_at !== null)
            ->max('paid_at');

        return [
            'id' => $this->id,
            'name' => $this->trade_name ?: $this->legal_name,
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'national_id' => $this->national_id,
            'wallet' => $this->whenLoaded('wallet', fn () => [
                'balance' => (float) ($this->wallet?->balance ?? 0),
            ]),
            'summary' => [
                'orders_count' => $invoices->count(),
                'total_debt' => round((float) $totalDebt, 2),
                'last_payment_date' => JalaliDate::toJalaliDateTime($lastPayment),
            ],
            'orders' => $invoices->map(function ($invoice) {
                return [
                    'order_id' => $invoice->id,
                    'order_number' => (string) $invoice->id,
                    'pre_invoice_code' => $invoice->pre_invoice_code,
                    'status' => $invoice->status?->value,
                    'status_label' => $invoice->status?->label(),
                    'total' => (float) $invoice->total,
                    'paid_amount' => $invoice->totalPaid(),
                    'debt_amount' => $invoice->customerDebtAmount(),
                    'cancellation_penalty' => $invoice->cancellationPenaltyAmount(),
                    'created_at' => JalaliDate::toJalaliDateTime($invoice->created_at),
                    'payments' => InvoicePaymentResource::collection($invoice->payments),
                ];
            })->values(),
        ];
    }
}
