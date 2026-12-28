<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Support\HappyCallAccess;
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
        $remainingAmount = $invoice->remainingPayableAmount();
        $fullyPaid = $remainingAmount <= 0;

        $readyBatches = $batches->filter(fn ($batch) => $batch->status === ProductionBatchStatus::Completed
            && $batch->delivered_to_delivery_at !== null);

        $canDeliver = $invoice->status === InvoiceStatus::ReadyForDelivery
            && $batches->isNotEmpty()
            && $completed
            && $handedToDelivery
            && $quantityMatches
            && $fullyPaid;

        $happyCall = $invoice->relationLoaded('happyCall') ? $invoice->happyCall : null;
        $hasAssignedSpecialist = $invoice->relationLoaded('happyCall')
            ? $happyCall?->crm_specialist_id !== null
            : HappyCallAccess::hasAssignedSpecialist($invoice);

        return [
            'id' => $invoice->id,
            // sady: شناسه لید برای نمایش تاریخچه کامل لید در صفحه ارزیابی
            'lead_id' => $invoice->lead_id,
            'pre_invoice_code' => $invoice->pre_invoice_code,
            'status' => $invoice->status?->value,
            'status_label' => $invoice->status?->label(),
            'customer' => $invoice->customer ? [
                'id' => $invoice->customer->id,
                'legal_name' => $invoice->customer->legal_name,
            ] : null,
            'order_quantity' => $orderQuantity,
            'production_quantity' => $productionQuantity,
            'delivered_quantity' => $invoice->customerDelivery ? (int) $invoice->customerDelivery->quantity : 0,
            'remaining_quantity' => $invoice->customerDelivery ? 0 : $orderQuantity,
            'batches_count' => $batches->count(),
            'completed_batches_count' => $batches->where('status', ProductionBatchStatus::Completed)->count(),
            'delivered_to_delivery_count' => $batches->whereNotNull('delivered_to_delivery_at')->count(),
            'progress' => $batches->count() > 0
                ? $batches->whereNotNull('delivered_to_delivery_at')->count().'/'.$batches->count()
                : '0/0',
            'can_deliver' => $canDeliver,
            'fully_paid' => $fullyPaid,
            'remaining_amount' => $remainingAmount,
            'blocked_reason' => $this->blockedReason(
                $invoice,
                $batches,
                $completed,
                $handedToDelivery,
                $quantityMatches,
                $fullyPaid,
            ),
            'ready_batches' => $readyBatches->map(fn ($batch) => [
                'id' => $batch->id,
                'quantity' => (int) $batch->quantity,
                'completed_at' => JalaliDate::toJalaliDateTime($batch->completed_at),
                'delivered_to_delivery_at' => JalaliDate::toJalaliDateTime($batch->delivered_to_delivery_at),
            ])->values(),
            'delivery' => $invoice->customerDelivery
                ? new CustomerDeliveryResource($invoice->customerDelivery)
                : null,
            'qualification_average' => $invoice->qualification_average !== null
                ? (float) $invoice->qualification_average
                : null,
            'qualification_completed_at' => JalaliDate::toJalaliDateTime($invoice->qualification_completed_at),
            'qualification_status' => $invoice->qualification_completed_at !== null ? 'completed' : 'pending',
            'has_assigned_crm_specialist' => $hasAssignedSpecialist,
            'crm_specialist' => $this->whenLoaded('happyCall', fn () => $happyCall?->crmSpecialist ? [
                'id' => $happyCall->crmSpecialist->id,
                'full_name' => trim($happyCall->crmSpecialist->first_name.' '.$happyCall->crmSpecialist->last_name),
            ] : null),
            'created_at' => JalaliDate::toJalaliDateTime($invoice->created_at),
        ];
    }

    protected function blockedReason(
        $invoice,
        $batches,
        bool $completed,
        bool $handedToDelivery,
        bool $quantityMatches,
        bool $fullyPaid,
    ): ?string {
        if ($invoice->customerDelivery) {
            return null;
        }

        if ($invoice->status === InvoiceStatus::Cancelled) {
            return 'سفارش لغو شده است.';
        }

        if (! $fullyPaid) {
            return 'تحویل سفارش تنها پس از پرداخت ۱۰۰٪ مبلغ سفارش امکان‌پذیر است.';
        }

        if ($batches->isEmpty()) {
            return 'برای این سفارش بچ تولیدی ثبت نشده است.';
        }

        if (! $completed) {
            $completedCount = $batches->where('status', ProductionBatchStatus::Completed)->count();

            return "{$completedCount}/{$batches->count()} بچ تکمیل شده است.";
        }

        if (! $handedToDelivery) {
            $handedCount = $batches->whereNotNull('delivered_to_delivery_at')->count();

            return "{$handedCount}/{$batches->count()} بچ به واحد تحویل ارسال شده است.";
        }

        if (! $quantityMatches) {
            return 'تعداد تولید با تعداد سفارش مطابقت ندارد.';
        }

        return null;
    }
}
