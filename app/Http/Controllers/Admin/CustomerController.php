<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\RejectCustomerAction;
use App\Actions\Crm\SaveCustomerAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\RejectCustomerRequest;
use App\Http\Requests\Customer\StoreCustomerRequest;
use App\Http\Requests\Customer\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $sortBy = in_array($request->input('sort_by'), ['id', 'legal_name', 'created_at'])
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $customers = Customer::query()
            ->whereNull('rejection_reason_id')
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('legal_name', 'like', "%{$request->search}%")
                ->orWhere('trade_name', 'like', "%{$request->search}%")
                ->orWhere('national_id', 'like', "%{$request->search}%")
                ->orWhere('sepidar_code', 'like', "%{$request->search}%")))
            ->when($request->filled('is_verified'), fn ($q) => $q->where('is_verified', $request->boolean('is_verified')))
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
        $customer->load(['addresses.state', 'addresses.city', 'customerUsers.user', 'wallet']);

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function store(StoreCustomerRequest $request): JsonResponse
    {
        $customer = (new SaveCustomerAction)->execute($request->validated());

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $customer = (new SaveCustomerAction)->execute($request->validated(), $customer);

        return ApiResponse::success(new CustomerResource($customer));
    }

    public function destroy(Customer $customer): Response
    {
        $customer->delete();

        return response()->noContent();
    }

    public function reject(RejectCustomerRequest $request, Customer $customer): Response
    {
        (new RejectCustomerAction)->execute(
            $customer,
            $request->integer('rejection_reason_id'),
            $request->input('rejection_notes')
        );

        return response()->noContent();
    }
}
