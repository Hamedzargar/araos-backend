<?php

namespace App\Http\Resources;

use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FinanceCustomerDebtResource extends JsonResource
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
            'customer' => [
                'id' => $this->id,
                'name' => $this->trade_name ?: $this->legal_name,
                'legal_name' => $this->legal_name,
                'trade_name' => $this->trade_name,
            ],
            'orders_count' => $invoices->count(),
            'total_debt' => round((float) $totalDebt, 2),
            'last_payment_date' => JalaliDate::toJalaliDateTime($lastPayment),
            'wallet_balance' => (float) ($this->wallet?->balance ?? 0),
        ];
    }
}
