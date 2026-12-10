<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\CreateSecondLeadAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CustomerLeadController extends Controller
{
    public function unitsWithNegotiator(Customer $customer): JsonResponse
    {
        $units = $customer->unitNegotiators()
            ->with('admin')
            ->get()
            ->map(fn (CustomerUnitNegotiator $binding) => [
                'organization_unit' => $binding->organization_unit,
                'admin' => $binding->admin ? [
                    'id' => $binding->admin->id,
                    'full_name' => trim($binding->admin->first_name.' '.$binding->admin->last_name),
                ] : null,
            ]);

        return ApiResponse::success($units);
    }

    public function store(StoreCustomerLeadRequest $request, Customer $customer): JsonResponse
    {
        $lead = (new CreateSecondLeadAction)->execute(
            $customer,
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(
            new LeadResource($lead->load(['customer', 'customerUser.user', 'inputSource'])),
            [],
            201,
        );
    }
}
