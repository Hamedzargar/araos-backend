<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Finance\PayInvoicePaymentAction;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\PayInvoicePaymentRequest;
use App\Http\Resources\FinanceDuePaymentResource;
use App\Models\InvoicePayment;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FinancePaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'source' => ['nullable', Rule::in([
                PaymentSource::InvoiceRemaining->value,
                PaymentSource::Credit->value,
            ])],
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'due_from' => ['nullable', new JalaliDateRule],
            'due_to' => ['nullable', new JalaliDateRule],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = InvoicePayment::query()
            ->whereIn('source', [
                PaymentSource::InvoiceRemaining->value,
                PaymentSource::Credit->value,
            ])
            ->when(isset($data['source']), fn ($q) => $q->where('source', $data['source']))
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['due_from']), fn ($q) => $q->where(
                'due_date',
                '>=',
                JalaliDate::parseDateInput($data['due_from'])?->toDateString()
            ))
            ->when(isset($data['due_to']), fn ($q) => $q->where(
                'due_date',
                '<=',
                JalaliDate::parseDateInput($data['due_to'])?->toDateString()
            ))
            ->when(isset($data['invoice_id']), fn ($q) => $q->where('invoice_id', (int) $data['invoice_id']))
            ->when(isset($data['customer_id']), fn ($q) => $q->whereHas(
                'invoice',
                fn ($invoice) => $invoice->where('customer_id', (int) $data['customer_id'])
            ))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->whereHas('invoice', fn ($invoice) => $invoice->where('pre_invoice_code', 'like', "%{$data['search']}%"))
                    ->orWhereHas('invoice.customer', fn ($customer) => $customer->where('legal_name', 'like', "%{$data['search']}%"))
                    ->orWhereHas('credit', fn ($credit) => $credit->where('credit_code', 'like', "%{$data['search']}%"))
            ));

        $payments = (clone $base)
            ->with(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit'])
            ->orderBy('due_date')
            ->orderBy('id')
            ->paginate((int) ($data['per_page'] ?? 20));

        $pending = (clone $base)->where('status', PaymentStatus::Pending->value);
        $paid = (clone $base)->where('status', PaymentStatus::Paid->value);
        $overdue = (clone $base)->where('status', PaymentStatus::Overdue->value);
        $invoiceRemaining = (clone $base)->where('source', PaymentSource::InvoiceRemaining->value);
        $credit = (clone $base)->where('source', PaymentSource::Credit->value);

        $metrics = [
            'pending' => (clone $pending)->count(),
            'pending_amount' => (float) (clone $pending)->sum('amount'),
            'paid' => (clone $paid)->count(),
            'paid_amount' => (float) (clone $paid)->sum('amount'),
            'overdue' => (clone $overdue)->count(),
            'overdue_amount' => (float) (clone $overdue)->sum('amount'),
            'total' => (clone $base)->count(),
            'total_amount' => (float) (clone $base)->sum('amount'),
            'invoice_remaining_count' => (clone $invoiceRemaining)->count(),
            'invoice_remaining_amount' => (float) (clone $invoiceRemaining)->sum('amount'),
            'credit_count' => (clone $credit)->count(),
            'credit_amount' => (float) (clone $credit)->sum('amount'),
        ];

        return FinanceDuePaymentResource::collection($payments)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($payments), ['metrics' => $metrics]),
        ]);
    }

    public function pay(PayInvoicePaymentRequest $request, InvoicePayment $payment): JsonResponse
    {
        $payment = (new PayInvoicePaymentAction)->execute(
            $payment,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'payment' => new FinanceDuePaymentResource($payment->load(['invoice.customer', 'invoice.items', 'invoice.payments', 'credit'])),
        ]);
    }
}
