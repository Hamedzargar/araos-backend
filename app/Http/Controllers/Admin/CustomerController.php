<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\SaveCustomerAction;
use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerLeadResource;
use App\Http\Resources\CustomerProfileResource;
use App\Http\Resources\CustomerPurchaseResource;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\CustomerScoreResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Rules\BooleanInput;
use App\Rules\JalaliDate as JalaliDateRule;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Customer::class);

        $request->validate([
            'exclude_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $sortBy = in_array($request->input('sort_by'), ['id', 'legal_name', 'created_at'])
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $user = $request->user();
        $scopedCrmSpecialist = $user->hasRole('crm-specialist') && ! $user->can('crm.customers.manage');

        $customers = Customer::query()
            ->when($scopedCrmSpecialist, fn ($q) => $q->whereHas(
                'unitCrmSpecialists',
                fn ($binding) => $binding->where('admin_id', $user->id),
            ))
            ->with(['unitCrmSpecialists' => fn ($q) => $q->where('admin_id', $user->id)])
            ->when($request->filled('exclude_id'), fn ($q) => $q->where('id', '!=', $request->integer('exclude_id')))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('legal_name', 'like', "%{$request->search}%")
                ->orWhere('trade_name', 'like', "%{$request->search}%")
                ->orWhere('national_id', 'like', "%{$request->search}%")
                ->orWhere('sepidar_code', 'like', "%{$request->search}%")))
            ->when($request->filled('is_active'), fn ($q) => $q->where('is_active', $request->boolean('is_active')))
            ->when($request->filled('industry'), fn ($q) => $q->where('industry', $request->industry))
            ->orderBy($sortBy, $sortDir)
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            CustomerResource::collection($customers),
            ApiResponse::paginationMeta($customers)
        );
    }

    public function show(Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $customer->load(['addresses.state', 'addresses.city', 'customerUsers.user', 'wallet']);

        return ApiResponse::success(new CustomerProfileResource($customer));
    }

    public function profile(Customer $customer): JsonResponse
    {
        return $this->show($customer);
    }

    public function purchases(Request $request, Customer $customer): JsonResponse|StreamedResponse
    {
        $this->authorize('view', $customer);

        $this->validatePurchaseFilters($request);

        if ($request->input('format') === 'csv') {
            return $this->exportPurchases($request, $customer);
        }

        $purchases = $this->purchaseQuery($customer, $request)
            ->paginate($request->integer('per_page', 5));

        return ApiResponse::success(
            CustomerPurchaseResource::collection($purchases),
            ApiResponse::paginationMeta($purchases)
        );
    }

    public function exportPurchases(Request $request, Customer $customer): StreamedResponse
    {
        $this->authorize('view', $customer);

        $this->validatePurchaseFilters($request);

        $purchases = $this->purchaseQuery($customer, $request)->get();
        $filename = "customer-{$customer->id}-purchases.csv";

        return response()->streamDownload(function () use ($purchases) {
            $handle = fopen('php://output', 'w');

            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, [
                'invoice_number',
                'status',
                'status_label',
                'amount',
                'quantity',
                'sales_expert',
                'date',
                'order_title',
                'order_subtitle',
            ]);

            foreach ($purchases as $invoice) {
                fputcsv($handle, [
                    $invoice->id,
                    $invoice->status?->value,
                    $invoice->status?->label(),
                    (float) $invoice->total,
                    (float) $invoice->items->sum('quantity'),
                    $invoice->salesExpertName(),
                    JalaliDate::toJalaliDate($invoice->created_at),
                    $invoice->orderName(),
                    $invoice->orderSubtitle(),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function leads(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $request->validate([
            'active' => ['sometimes', new BooleanInput],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $leads = $customer->leads()
            ->with(['admin', 'inputSource'])
            ->when($request->boolean('active'), fn ($q) => $q->whereNotIn('stage', [
                LeadStage::ColdPool->value,
                LeadStage::DeathPool->value,
                LeadStage::Cancelled->value,
                LeadStage::Invoiced->value,
            ]))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 5));

        return ApiResponse::success(
            CustomerLeadResource::collection($leads),
            ApiResponse::paginationMeta($leads)
        );
    }

    public function scores(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $scores = $customer->invoices()
            ->with(['items.bundle.bundleCategory'])
            ->whereNotNull('qualification_average')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 5));

        return ApiResponse::success(
            CustomerScoreResource::collection($scores),
            ApiResponse::paginationMeta($scores)
        );
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $this->authorize('create', Customer::class);

        $customer = (new SaveCustomerAction)->execute($request->validated());

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);

        $customer = (new SaveCustomerAction)->execute($request->validated(), $customer);

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function destroy(Customer $customer): Response
    {
        $this->authorize('delete', $customer);

        $customer->delete();

        return response()->noContent();
    }

    public function activate(Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);

        $customer->update(['is_active' => true]);

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function deactivate(Customer $customer): JsonResponse
    {
        $this->authorize('update', $customer);

        $customer->update(['is_active' => false]);

        return ApiResponse::success(new CustomerResource($customer));
    }

    protected function validatePurchaseFilters(Request $request): void
    {
        $request->validate([
            'status' => ['sometimes', Rule::enum(InvoiceStatus::class)],
            'from' => ['sometimes', new JalaliDateRule],
            'to' => ['sometimes', new JalaliDateRule],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'format' => ['sometimes', 'in:csv,json'],
        ]);
    }

    protected function purchaseQuery(Customer $customer, Request $request): Builder
    {
        return Invoice::query()
            ->where('customer_id', $customer->id)
            ->with(['items.bundle.bundleCategory', 'creator', 'lead.admin'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('from'), function ($q) use ($request) {
                $from = JalaliDate::parseDateInput($request->input('from'));

                if ($from) {
                    $q->whereDate('created_at', '>=', $from);
                }
            })
            ->when($request->filled('to'), function ($q) use ($request) {
                $to = JalaliDate::parseDateInput($request->input('to'));

                if ($to) {
                    $q->whereDate('created_at', '<=', $to);
                }
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
