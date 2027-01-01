<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\CreateCustomerLeadAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerLeadRequest;
use App\Http\Resources\LeadResource;
use App\Models\Customer;
use App\Models\CustomerUnitNegotiator;
use App\Support\ApiResponse;
use App\Support\SaleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CustomerLeadController extends Controller
{
    public function unitsWithNegotiator(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $user = $request->user();
        abort_unless(
            $user->can('crm.customers.manage') || $user->can('crm.customers.request-lead'),
            403,
        );

        $query = $customer->unitNegotiators()->with('admin');

        if (! $user->can('crm.customers.manage')) {
            $assignedUnits = $customer->unitCrmSpecialists()
                ->where('admin_id', $user->id)
                ->pluck('organization_unit');

            $query->whereIn('organization_unit', $assignedUnits);
        }

        $units = $query
            ->get()
            ->filter(fn (CustomerUnitNegotiator $binding) => $binding->admin
                && SaleAccess::isAssignableNegotiator($binding->admin))
            ->map(fn (CustomerUnitNegotiator $binding) => [
                'organization_unit' => $binding->organization_unit,
                'admin' => [
                    'id' => $binding->admin->id,
                    'full_name' => trim($binding->admin->first_name.' '.$binding->admin->last_name),
                ],
            ])
            ->values();

        return ApiResponse::success($units);
    }

    public function store(StoreCustomerLeadRequest $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $user = $request->user();
        abort_unless(
            $user->can('crm.customers.manage') || $user->can('crm.customers.request-lead'),
            403,
        );

        $data = $request->validated();
        $unit = (string) $data['organizational_unit'];

        if (! $user->can('crm.customers.manage')) {
            $isAssignedUnit = $customer->unitCrmSpecialists()
                ->where('organization_unit', $unit)
                ->where('admin_id', $user->id)
                ->exists();

            if (! $isAssignedUnit) {
                throw ValidationException::withMessages([
                    'organizational_unit' => 'این واحد سازمانی به شما تخصیص نیافته است.',
                ]);
            }
        }

        $negotiatorBinding = $customer->unitNegotiators()
            ->where('organization_unit', $unit)
            ->with('admin')
            ->first();

        if (! $negotiatorBinding?->admin
            || ! SaleAccess::isAssignableNegotiator($negotiatorBinding->admin)) {
            throw ValidationException::withMessages([
                'organizational_unit' => 'برای این واحد سازمانی کارشناس فروش معتبر ثبت نشده است.',
            ]);
        }

        $lead = (new CreateCustomerLeadAction)->execute(
            $customer,
            $data,
            auth('admin-api')->id(),
        );

        return ApiResponse::success(
            new LeadResource($lead->load(['customer', 'customerUser.user', 'inputSource', 'invoice'])),
            [],
            201,
        );
    }
}
