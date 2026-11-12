<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Finance\ApproveInvoicePaymentAction;
use App\Actions\Finance\ApprovePreInvoiceAction;
use App\Actions\Finance\RejectInvoicePaymentAction;
use App\Actions\Finance\RejectPreInvoiceAction;
use App\Enums\PaymentSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\RejectInvoicePaymentRequest;
use App\Http\Requests\Finance\RejectPreInvoiceRequest;
use App\Http\Resources\FinancePaymentResource;
use App\Http\Resources\FinancePreInvoiceResource;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Finance approval queue for pre-invoices. The listing is payment-centric: one
 * row per payment, enriched with its order (invoice) context.
 */
class FinancePreInvoiceController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $payments = InvoicePayment::query()
            ->whereIn('source', [
                PaymentSource::Manual->value,
                PaymentSource::Coupon->value,
                PaymentSource::Wallet->value,
                PaymentSource::Credit->value,
            ])
            ->with(['invoice.customer', 'invoice.payments'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('invoice_status'), fn ($q) => $q->whereHas(
                'invoice',
                fn ($q) => $q->where('status', $request->input('invoice_status')),
            ))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return FinancePaymentResource::collection($payments);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return ApiResponse::success(['invoice' => new FinancePreInvoiceResource($this->loadInvoice($invoice))]);
    }

    public function approve(Invoice $invoice, InvoicePayment $payment): JsonResponse
    {
        $invoice = (new ApproveInvoicePaymentAction)->execute($invoice, $payment, auth('admin-api')->id());

        return ApiResponse::success(['invoice' => new FinancePreInvoiceResource($this->loadInvoice($invoice))]);
    }

    public function reject(RejectInvoicePaymentRequest $request, Invoice $invoice, InvoicePayment $payment): JsonResponse
    {
        $invoice = (new RejectInvoicePaymentAction)->execute(
            $invoice,
            $payment,
            (int) $request->validated()['rejection_reason_id'],
            $request->validated()['rejection_notes'] ?? null,
        );

        return ApiResponse::success(['invoice' => new FinancePreInvoiceResource($this->loadInvoice($invoice))]);
    }

    /**
     * Approve the pre-invoice as a whole (no pending payment to approve, e.g.
     * cash-only orders). Converts it to `finance_approved`.
     */
    public function approveInvoice(Invoice $invoice): JsonResponse
    {
        $invoice = (new ApprovePreInvoiceAction)->execute($invoice, auth('admin-api')->id());

        return ApiResponse::success(['invoice' => new FinancePreInvoiceResource($this->loadInvoice($invoice))]);
    }

    /**
     * Reject the pre-invoice as a whole (records the reason + notes).
     */
    public function rejectInvoice(RejectPreInvoiceRequest $request, Invoice $invoice): JsonResponse
    {
        $invoice = (new RejectPreInvoiceAction)->execute(
            $invoice,
            (int) $request->validated()['rejection_reason_id'],
            $request->validated()['rejection_notes'] ?? null,
        );

        return ApiResponse::success(['invoice' => new FinancePreInvoiceResource($this->loadInvoice($invoice))]);
    }

    protected function loadInvoice(Invoice $invoice): Invoice
    {
        return $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent',
            'payments.receipt',
        ]);
    }
}
