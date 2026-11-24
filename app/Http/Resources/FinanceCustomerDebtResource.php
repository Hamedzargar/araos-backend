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
        $overdueDebt = $invoices->sum(fn ($invoice) => $invoice->overdueDebtAmount());
        $decisionCount = $payments->filter(fn ($payment) => $payment->decisionRequired())->count();
        $nextDue = $payments
            ->filter(fn ($payment) => in_array($payment->status?->value, ['pending', 'paid'], true))
            ->map(fn ($payment) => $payment->decisionDate())
            ->filter()
            ->sort()
            ->first();
        $lastPayment = $payments
            ->filter(fn ($payment) => $payment->status?->value === 'paid' && $payment->paid_at !== null)
            ->max('paid_at');

        return [
            'id' => $this->id,
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'national_id' => $this->national_id,
            'wallet_balance' => (float) ($this->wallet?->balance ?? 0),
            'total_debt' => round((float) $totalDebt, 2),
            'overdue_debt' => round((float) $overdueDebt, 2),
            'decision_required_count' => $decisionCount,
            'next_due_date' => JalaliDate::toJalaliDate($nextDue),
            'last_payment_date' => JalaliDate::toJalaliDateTime($lastPayment),
        ];
    }
}
