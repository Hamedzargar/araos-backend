<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Support\JalaliDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;
        $batches = $invoice->relationLoaded('productionBatches') ? $invoice->productionBatches : collect();
        $items = $invoice->relationLoaded('items') ? $invoice->items : collect();

        $orderQuantity = (int) round((float) $items->sum('quantity'));
        $productionQuantity = (int) round((float) $batches
            ->where('status', ProductionBatchStatus::Completed)
            ->sum('quantity'));

        $completed = $batches->every(fn ($batch) => $batch->status === ProductionBatchStatus::Completed);
        $handedToDelivery = $batches->every(fn ($batch) => $batch->delivered_to_delivery_at !== null);
        $quantityMatches = $orderQuantity === $productionQuantity;

        $canDeliver = $invoice->status === InvoiceStatus::ReadyForDelivery
            && $batches->isNotEmpty()
            && $completed
            && $handedToDelivery
            && $quantityMatches;

        return [
            'id' => $invoice->id,
            'pre_invoice_code' => $invoice->pre_invoice_code,
            'status' => $invoice->status?->value,
            'status_label' => $invoice->status?->label(),
            'customer' => $invoice->customer ? [
                'id' => $invoice->customer->id,
                'legal_name' => $invoice->customer->legal_name,
            ] : null,
            'order_quantity' => $orderQuantity,
            'production_quantity' => $productionQuantity,
            'batches_count' => $batches->count(),
            'completed_batches_count' => $batches->where('status', ProductionBatchStatus::Completed)->count(),
            'delivered_to_delivery_count' => $batches->whereNotNull('delivered_to_delivery_at')->count(),
            'can_deliver' => $canDeliver,
            'blocked_reason' => $this->blockedReason(
                $invoice,
                $batches,
                $completed,
                $handedToDelivery,
                $quantityMatches,
            ),
            'delivery' => $invoice->customerDelivery
                ? new CustomerDeliveryResource($invoice->customerDelivery)
                : null,
            'qualification_average' => $invoice->qualification_average !== null
                ? (float) $invoice->qualification_average
                : null,
            'qualification_completed_at' => JalaliDate::toJalaliDateTime($invoice->qualification_completed_at),
            'created_at' => JalaliDate::toJalaliDateTime($invoice->created_at),
        ];
    }

    protected function blockedReason(
        $invoice,
        $batches,
        bool $completed,
        bool $handedToDelivery,
        bool $quantityMatches,
    ): ?string {
        if ($invoice->customerDelivery) {
            return null;
        }

        if ($invoice->status === InvoiceStatus::FinanceApproved) {
            return 'این سفارش هنوز وارد مرحله تامین نشده است.';
        }

        if ($invoice->status === InvoiceStatus::Supply) {
            return 'ابتدا تامین باید تکمیل شود.';
        }

        if ($invoice->status === InvoiceStatus::Production) {
            return 'این سفارش هنوز آماده تحویل نشده است.';
        }

        if ($invoice->status !== InvoiceStatus::ReadyForDelivery) {
            return 'این سفارش در وضعیت آماده تحویل نیست.';
        }

        if ($batches->isEmpty()) {
            return 'برای این سفارش بچ تولیدی ثبت نشده است.';
        }

        if (! $completed) {
            return 'همه بچ‌های تولید باید تکمیل شده باشند.';
        }

        if (! $handedToDelivery) {
            return 'همه بچ‌ها باید به واحد تحویل ارسال شده باشند.';
        }

        if (! $quantityMatches) {
            return 'تعداد تولید با تعداد سفارش مطابقت ندارد.';
        }

        return null;
    }
}
