<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Finance\ExtendInvoicePaymentDueDateAction;
use App\Actions\Finance\MarkInvoicePaymentBouncedAction;
use App\Actions\Finance\MarkInvoicePaymentOverdueAction;
use App\Actions\Finance\MarkInvoicePaymentPaidAction;
use App\Actions\Finance\PayInvoicePaymentAction;
use App\Enums\PaymentMethod;
use App\Enums\PaymentSource;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Finance\ExtendInvoicePaymentRequest;
use App\Http\Requests\Finance\PayInvoicePaymentRequest;
use App\Http\Resources\FinanceDuePaymentResource;
use App\Models\InvoicePayment;
use App\Rules\BooleanInput;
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
            'decision_required' => ['nullable', new BooleanInput],
            'due_from' => ['nullable', new JalaliDateRule],
            'due_to' => ['nullable', new JalaliDateRule],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = InvoicePayment::query()
            ->where(function ($query) {
                $query->whereIn('source', [
                    PaymentSource::InvoiceRemaining->value,
                    PaymentSource::Credit->value,
                ])->orWhere(fn ($query) => $query
                    ->where('source', PaymentSource::Manual->value)
                    ->where('method', PaymentMethod::Check->value));
            })
            // Cancelled payments are dead: keep them out of the active queue and
            // metrics unless the caller explicitly filters by `status=cancelled`.
            ->when(($data['status'] ?? null) !== PaymentStatus::Cancelled->value, fn ($q) => $q->where('status', '!=', PaymentStatus::Cancelled->value))
            ->when($request->boolean('decision_required'), function ($query) {
                $today = now()->toDateString();

                $query->where(function ($query) use ($today) {
                    $query->where(fn ($query) => $query
                        ->where('method', PaymentMethod::Check->value)
                        ->where('status', PaymentStatus::Pending->value)
                        ->whereRaw('COALESCE(check_due_date, due_date) <= ?', [$today]))
                        ->orWhere(fn ($query) => $query
                            ->where('method', PaymentMethod::Credit->value)
                            ->where('status', PaymentStatus::Paid->value)
                            ->whereDate('due_date', '<=', $today));
                });
            })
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
        $bounced = (clone $base)->where('status', PaymentStatus::Bounced->value);
        $invoiceRemaining = (clone $base)->where('source', PaymentSource::InvoiceRemaining->value);
        $credit = (clone $base)->where('source', PaymentSource::Credit->value);
        $today = now()->toDateString();
        $decisionRequired = (clone $base)->where(function ($query) use ($today) {
            $query->where(fn ($query) => $query
                ->where('method', PaymentMethod::Check->value)
                ->where('status', PaymentStatus::Pending->value)
                ->whereRaw('COALESCE(check_due_date, due_date) <= ?', [$today]))
                ->orWhere(fn ($query) => $query
                    ->where('method', PaymentMethod::Credit->value)
                    ->where('status', PaymentStatus::Paid->value)
                    ->whereDate('due_date', '<=', $today));
        });

        $metrics = [
            'pending' => (clone $pending)->count(),
            'pending_amount' => (float) (clone $pending)->sum('amount'),
            'paid' => (clone $paid)->count(),
            'paid_amount' => (float) (clone $paid)->sum('amount'),
            'overdue' => (clone $overdue)->count(),
            'overdue_amount' => (float) (clone $overdue)->sum('amount'),
            'bounced' => (clone $bounced)->count(),
            'bounced_amount' => (float) (clone $bounced)->sum('amount'),
            'decision_required' => (clone $decisionRequired)->count(),
            'decision_required_amount' => (float) (clone $decisionRequired)->sum('amount'),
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

    public function markPaid(InvoicePayment $payment): JsonResponse
    {
        $payment = (new MarkInvoicePaymentPaidAction)->execute($payment);

        return ApiResponse::success([
            'payment' => new FinanceDuePaymentResource($payment),
        ]);
    }

    public function markBounced(InvoicePayment $payment): JsonResponse
    {
        $payment = (new MarkInvoicePaymentBouncedAction)->execute($payment);

        return ApiResponse::success([
            'payment' => new FinanceDuePaymentResource($payment),
        ]);
    }

    public function markOverdue(InvoicePayment $payment): JsonResponse
    {
        $payment = (new MarkInvoicePaymentOverdueAction)->execute($payment);

        return ApiResponse::success([
            'payment' => new FinanceDuePaymentResource($payment),
        ]);
    }

    public function extend(ExtendInvoicePaymentRequest $request, InvoicePayment $payment): JsonResponse
    {
        $payment = (new ExtendInvoicePaymentDueDateAction)->execute(
            $payment,
            (string) $request->validated()['due_date'],
        );

        return ApiResponse::success([
            'payment' => new FinanceDuePaymentResource($payment),
        ]);
    }
}
