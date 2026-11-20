<?php

namespace App\Http\Resources;

use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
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
        $credited = $this->approvedCreditsAmount();
        $conversionPaid = $this->conversionPaidAmount();
        $conversionBase = $this->conversionBaseAmount();
        $payments = $this->relationLoaded('payments')
            ? $this->payments->reject(fn ($payment) => $payment->source === PaymentSource::Coupon)->values()
            : null;
        $current = $payments?->firstWhere('status', PaymentStatus::Pending);

        $data = [
            ...$base,
            'order_name' => $this->orderName(),
            'paid_amount' => $paid,
            'credited_amount' => $credited,
            'coupon_discount_amount' => $this->couponDiscountAmount(),
            'conversion_base_amount' => $conversionBase,
            'conversion_paid_amount' => $conversionPaid,
            'paid_percent' => $conversionBase > 0 ? round($conversionPaid / $conversionBase * 100, 2) : 0.0,
            'remaining_amount' => round(max(0, $conversionBase - $conversionPaid), 2),
            'invoice_threshold_percent' => round((float) config('pricing.invoice_conversion_threshold', 0.70) * 100, 2),
            'current_payment' => $current ? (float) $current->amount : null,
        ];

        if ($payments !== null) {
            $data['payments'] = InvoicePaymentResource::collection($payments);
        }

        return $data;
    }
}
