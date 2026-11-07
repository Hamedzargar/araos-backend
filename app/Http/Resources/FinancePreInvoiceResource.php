<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Finance detail for a pre-invoice: the standard pre-invoice shape plus the
 * finance extras. `remaining_amount` here means total − paid (the actual unpaid
 * balance), unlike the sales resource where it means total − advance.
 */
class FinancePreInvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $base = (new PreInvoiceResource($this->resource))->toArray($request);

        $paid = $this->totalPaid();
        $total = (float) $this->total;
        $credited = $this->approvedCreditsAmount();
        $conversionPaid = $this->conversionPaidAmount();
        $current = $this->currentPayment();

        return [
            ...$base,
            'order_name' => $this->orderName(),
            'paid_amount' => $paid,
            'credited_amount' => $credited,
            'conversion_paid_amount' => $conversionPaid,
            'paid_percent' => $total > 0 ? round($conversionPaid / $total * 100, 2) : 0.0,
            'remaining_amount' => round(max(0, $total - $conversionPaid), 2),
            'invoice_threshold_percent' => round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2),
            'current_payment' => $current ? (float) $current->amount : null,
        ];
    }
}
