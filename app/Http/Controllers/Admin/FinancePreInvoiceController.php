<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Finance\ApproveInvoicePaymentAction;
use App\Actions\Finance\ApprovePreInvoiceAction;
use App\Actions\Finance\RejectInvoicePaymentAction;
use App\Actions\Finance\RejectPreInvoiceAction;
use App\Actions\PreInvoice\ApproveInvoiceCancellationAction;
use App\Actions\PreInvoice\RejectInvoiceCancellationAction;
use App\Enums\InvoiceCancellationRequestStatus;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ApproveInvoiceCancellationRequest;
use App\Http\Requests\Finance\RejectInvoicePaymentRequest;
use App\Http\Requests\Finance\RejectPreInvoiceRequest;
use App\Http\Resources\FinancePaymentResource;
use App\Http\Resources\FinancePreInvoiceResource;
use App\Http\Resources\InvoiceCancellationRequestDetailResource;
use App\Http\Resources\InvoiceCancellationRequestResource;
use App\Models\Invoice;
use App\Models\InvoiceCancellationRequest;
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
                PaymentSource::Wallet->value,
                PaymentSource::Credit->value,
            ])
            // Cancelled payments are dead: keep them out of the approval queue
            // unless the caller explicitly filters by `status=cancelled`.
            ->when($request->input('status') !== PaymentStatus::Cancelled->value, fn ($q) => $q->where('status', '!=', PaymentStatus::Cancelled->value))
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
            auth('admin-api')->id(),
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

    public function cancellationRequests(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
                $items = is_array($value) ? $value : [$value];

                foreach ($items as $item) {
                    if (! is_string($item)) {
                        $fail('وضعیت انتخاب‌شده معتبر نیست.');

                        return;
                    }

                    foreach (explode(',', $item) as $part) {
                        $part = trim($part);

                        if ($part === '') {
                            continue;
                        }

                        if ($part !== 'done' && InvoiceCancellationRequestStatus::tryFrom($part) === null) {
                            $fail('وضعیت انتخاب‌شده معتبر نیست.');

                            return;
                        }
                    }
                }
            }],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $statuses = $this->parseStatuses($data['status'] ?? null);

        if (in_array('done', $statuses, true)) {
            $statuses = array_merge($statuses, [
                InvoiceCancellationRequestStatus::Approved->value,
                InvoiceCancellationRequestStatus::Rejected->value,
            ]);
        }

        $statuses = array_values(array_unique(array_filter(
            $statuses,
            fn (string $status) => $status !== 'done',
        )));

        $search = isset($data['search']) ? trim($data['search']) : null;

        $requests = InvoiceCancellationRequest::query()
            ->with(['invoice.customer', 'requester', 'decider'])
            ->when($statuses !== [], fn ($q) => $q->whereIn('status', $statuses))
            ->when(isset($data['invoice_id']), fn ($q) => $q->where('invoice_id', (int) $data['invoice_id']))
            ->when($search !== null && $search !== '', function ($q) use ($search) {
                $q->where(function ($q) use ($search) {
                    $q->whereHas('invoice', fn ($invoice) => $invoice->where('pre_invoice_code', 'like', "%{$search}%")->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$search}%"]))
                        ->orWhereHas('invoice.customer', fn ($customer) => $customer
                            ->where('legal_name', 'like', "%{$search}%")
                            ->orWhere('trade_name', 'like', "%{$search}%"));

                    if (ctype_digit($search)) {
                        $q->orWhere('id', (int) $search);
                    }
                });
            })
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20));

        return InvoiceCancellationRequestResource::collection($requests);
    }

    /**
     * @return array<int, string>
     */
    protected function parseStatuses(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        $items = is_array($value) ? $value : [$value];
        $statuses = [];

        foreach ($items as $item) {
            if (! is_string($item)) {
                continue;
            }

            foreach (explode(',', $item) as $part) {
                $part = trim($part);

                if ($part !== '') {
                    $statuses[] = $part;
                }
            }
        }

        return $statuses;
    }

    public function cancellationRequestDetail(InvoiceCancellationRequest $cancellationRequest): JsonResponse
    {
        $cancellationRequest->load([
            'requester',
            'decider',
            'invoice.customer.customerUsers.user',
            'invoice.items',
            'invoice.credits',
            'invoice.supplyOrders.stages',
        ]);

        return ApiResponse::success([
            'cancellation_request' => new InvoiceCancellationRequestDetailResource($cancellationRequest),
        ]);
    }

    public function approveCancellation(
        ApproveInvoiceCancellationRequest $request,
        InvoiceCancellationRequest $cancellationRequest,
    ): JsonResponse {
        $data = $request->validated();

        $cancellationRequest = (new ApproveInvoiceCancellationAction)->execute(
            $cancellationRequest,
            (float) $data['cancellation_penalty'],
            auth('admin-api')->id(),
            $data['cancellation_notes'] ?? null,
        );

        return ApiResponse::success([
            'cancellation_request' => new InvoiceCancellationRequestResource($cancellationRequest),
            'invoice' => new FinancePreInvoiceResource($this->loadInvoice($cancellationRequest->invoice)),
        ]);
    }

    public function rejectCancellation(
        RejectPreInvoiceRequest $request,
        InvoiceCancellationRequest $cancellationRequest,
    ): JsonResponse {
        $data = $request->validated();

        $cancellationRequest = (new RejectInvoiceCancellationAction)->execute(
            $cancellationRequest,
            (int) $data['rejection_reason_id'],
            $data['rejection_notes'] ?? null,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'cancellation_request' => new InvoiceCancellationRequestResource($cancellationRequest),
            'invoice' => new FinancePreInvoiceResource($this->loadInvoice($cancellationRequest->invoice)),
        ]);
    }

    protected function loadInvoice(Invoice $invoice): Invoice
    {
        return $invoice->load([
            'lead', 'customer', 'customerUser.user', 'deliveryAddress',
            'creator', 'items.bundle', 'items.components.product.parent',
            'payments.receipt', 'latestCancellationRequest',
        ]);
    }
}
