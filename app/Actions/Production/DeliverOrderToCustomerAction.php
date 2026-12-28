<?php

namespace App\Actions\Production;

use App\Actions\Crm\EnsureHappyCallAction;
use App\Actions\PreInvoice\SyncInvoiceStageAction;
use App\Actions\PreInvoice\TransitionInvoiceStatusAction;
use App\Enums\InvoiceStatus;
use App\Enums\ProductionBatchStatus;
use App\Models\Admin;
use App\Models\CustomerDelivery;
use App\Models\Invoice;
use App\Support\DelayedOrderGate;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Delivers the whole order to the customer. The order is shown in the delivery
 * listing as soon as some batches are ready, but the final delivery requires
 * every batch to be completed and handed to the delivery unit, and the order to
 * be 100% paid.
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

        (new SyncInvoiceStageAction)->execute($invoice);
        $invoice = $invoice->fresh();

        if ($invoice->status === InvoiceStatus::Cancelled) {
            throw ValidationException::withMessages([
                'invoice' => 'سفارش لغو شده است.',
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

        if (! $invoice->isFullyPaid()) {
            throw ValidationException::withMessages([
                'invoice' => 'تحویل سفارش تنها پس از پرداخت ۱۰۰٪ مبلغ سفارش امکان‌پذیر است.',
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
            (new EnsureHappyCallAction)->execute($invoice->fresh());

            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
            $recipients = Notifier::withPermission(
                'production.deliveries.manage',
                'production.deliveries.view',
                'sales.leads.super-negotiator',
                'finance.pre-invoices.manage',
            );

            if ($invoice->created_by) {
                $recipients->push(Admin::find($invoice->created_by));
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::orderDelivered($invoice, $delivery, $actor),
                $actor,
            );

            return $delivery->fresh(['invoice.customer', 'creator']);
        });
    }
}
