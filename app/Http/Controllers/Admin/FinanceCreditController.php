<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Credit\ApproveCreditAction;
use App\Actions\Credit\RejectCreditAction;
use App\Enums\CreditStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Credit\ApproveCreditRequest;
use App\Http\Requests\Credit\RejectCreditRequest;
use App\Http\Resources\CreditResource;
use App\Models\Credit;
use App\Models\RejectionReason;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class FinanceCreditController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(CreditStatus::class)],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'due_from' => ['nullable', new JalaliDateRule],
            'due_to' => ['nullable', new JalaliDateRule],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $base = Credit::query()
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['invoice_id']), fn ($q) => $q->where('invoice_id', (int) $data['invoice_id']))
            ->when(isset($data['customer_id']), fn ($q) => $q->whereHas(
                'invoice',
                fn ($invoice) => $invoice->where('customer_id', (int) $data['customer_id'])
            ))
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
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('credit_code', 'like', "%{$data['search']}%")
                    ->orWhere('customer_name', 'like', "%{$data['search']}%")
                    ->orWhere('customer_phone', 'like', "%{$data['search']}%")
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->where('pre_invoice_code', 'like', "%{$data['search']}%"))
                    ->orWhereHas('invoice.customer', fn ($customer) => $customer->where('legal_name', 'like', "%{$data['search']}%"))
            ));

        $credits = (clone $base)
            ->with($this->relations())
            ->orderByDesc('created_at')
            ->paginate((int) ($data['per_page'] ?? 20));

        $awaitingFinance = (clone $base)->where('status', CreditStatus::SignedDocumentUploaded->value);
        $approvedCredits = (clone $base)->whereIn('status', [
            CreditStatus::Approved->value,
            CreditStatus::Consumed->value,
            CreditStatus::Paid->value,
        ]);
        $rejectedCredits = (clone $base)->where('status', CreditStatus::Rejected->value);

        $metrics = [
            'awaiting_finance' => (clone $awaitingFinance)->count(),
            'awaiting_finance_amount' => (float) (clone $awaitingFinance)->sum('requested_amount'),
            'approved' => (clone $approvedCredits)->count(),
            'approved_amount' => (float) (clone $approvedCredits)->sum('approved_amount'),
            'rejected' => (clone $rejectedCredits)->count(),
            'rejected_amount' => (float) (clone $rejectedCredits)->sum('requested_amount'),
            'total' => (clone $base)->count(),
            'total_requested_amount' => (float) (clone $base)->sum('requested_amount'),
            'total_approved_amount' => (float) (clone $approvedCredits)->sum('approved_amount'),
        ];

        return CreditResource::collection($credits)->additional([
            'meta' => array_merge(ApiResponse::paginationMeta($credits), ['metrics' => $metrics]),
        ]);
    }

    public function show(Credit $credit): JsonResponse
    {
        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function approve(ApproveCreditRequest $request, Credit $credit): JsonResponse
    {
        $credit = (new ApproveCreditAction)->execute(
            $credit,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function reject(RejectCreditRequest $request, Credit $credit): JsonResponse
    {
        $credit = (new RejectCreditAction)->execute(
            $credit,
            (int) $request->validated()['rejection_reason_id'],
            $request->validated()['rejection_notes'] ?? null,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'credit' => new CreditResource($credit->load($this->relations())),
        ]);
    }

    public function rejectionReasons(): JsonResponse
    {
        $reasons = RejectionReason::query()
            ->where('context', 'credit')
            ->where('is_active', true)
            ->orderBy('title')
            ->get(['id', 'title']);

        return ApiResponse::success([
            'rejection_reasons' => $reasons->map(fn (RejectionReason $reason) => [
                'id' => $reason->id,
                'title' => $reason->title,
            ])->values(),
        ]);
    }

    protected function relations(): array
    {
        return [
            'invoice.customer',
            'signedMedia',
            'requester',
            'approver',
            'rejector',
            'rejectionReason',
            'payment',
        ];
    }
}
