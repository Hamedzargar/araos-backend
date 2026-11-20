<?php

namespace App\Actions\Production;

use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Actions\PreInvoice\TransitionInvoiceStatusAction;
use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Models\CustomerDelivery;
use App\Models\Invoice;
use App\Support\DelayedOrderGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivers a completed order to the customer. Requires every production batch
 * to be completed and handed to the delivery unit, and the produced quantity to
 * match the ordered quantity.
 */
class DeliverOrderToCustomerAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Invoice $invoice, array $data, ?int $adminId = null): CustomerDelivery
    {
        if ($existing = $invoice->customerDelivery) {
            return $existing;
        }

        // Advance production → ready_for_delivery when all batches are completed.
        (new SyncInvoiceStageAction)->execute($invoice);
        $invoice = $invoice->fresh();

        if ($invoice->status !== InvoiceStatus::ReadyForDelivery) {
            throw ValidationException::withMessages([
                'invoice' => 'سفارش در وضعیت آماده تحویل نیست.',
            ]);
        }

        (new DelayedOrderGate)->assertClear($invoice);

        $batches = $invoice->productionBatches()->get();

        if ($batches->isEmpty()) {
            throw ValidationException::withMessages([
                'invoice' => 'برای این سفارش بچ تولیدی ثبت نشده است.',
            ]);
        }

        if ($batches->contains(fn ($batch) => $batch->status !== ProductionBatchStatus::Completed)) {
            throw ValidationException::withMessages([
                'invoice' => 'همه بچ‌های تولید باید تکمیل شده باشند.',
            ]);
        }

        if ($batches->contains(fn ($batch) => $batch->delivered_to_delivery_at === null)) {
            throw ValidationException::withMessages([
                'invoice' => 'همه بچ‌ها باید به واحد تحویل ارسال شده باشند.',
            ]);
        }

        $orderQuantity = (int) round((float) $invoice->items()->sum('quantity'));
        $productionQuantity = (int) round((float) $batches->sum('quantity'));

        if ($orderQuantity !== $productionQuantity) {
            throw ValidationException::withMessages([
                'invoice' => 'تعداد تولید با تعداد سفارش مطابقت ندارد.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $data, $adminId, $orderQuantity) {
            $delivery = CustomerDelivery::create([
                'invoice_id' => $invoice->id,
                'receiver_name' => $data['receiver_name'],
                'quantity' => $orderQuantity,
                'delivered_at' => now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $adminId,
            ]);

            (new TransitionInvoiceStatusAction)->execute($invoice, InvoiceStatus::Completed, $adminId);

            return $delivery->fresh(['invoice.customer', 'creator']);
        });
    }
}
