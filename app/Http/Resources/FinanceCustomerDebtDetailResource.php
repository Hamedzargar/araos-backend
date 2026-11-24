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

        return [
            'id' => $this->id,
            'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name,
            'national_id' => $this->national_id,
            'wallet' => $this->whenLoaded('wallet', fn () => [
                'balance' => (float) ($this->wallet?->balance ?? 0),
            ]),
            'total_debt' => round((float) $invoices->sum(fn ($invoice) => $invoice->customerDebtAmount()), 2),
            'overdue_debt' => round((float) $invoices->sum(fn ($invoice) => $invoice->overdueDebtAmount()), 2),
            'decision_required_count' => $payments->filter(fn ($payment) => $payment->decisionRequired())->count(),
            'invoices' => $invoices->map(function ($invoice) {
                return [
                    'id' => $invoice->id,
                    'pre_invoice_code' => $invoice->pre_invoice_code,
                    'status' => $invoice->status?->value,
                    'status_label' => $invoice->status?->label(),
                    'total' => (float) $invoice->total,
                    'paid_amount' => $invoice->refundablePaidAmount(),
                    'debt_amount' => $invoice->customerDebtAmount(),
                    'cancellation_penalty' => $invoice->cancellationPenaltyAmount(),
                    'payments' => InvoicePaymentResource::collection($invoice->payments),
                ];
            })->values(),
        ];
    }
}
