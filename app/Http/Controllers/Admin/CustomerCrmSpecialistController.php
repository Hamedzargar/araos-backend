<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\ResolveCustomerUnitCrmSpecialistAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\CustomerUnitCrmSpecialistResource;
use App\Models\Admin;
use App\Models\Customer;
use App\Rules\ValidLeadOption;
use App\Support\ApiResponse;
use App\Support\CrmAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomerCrmSpecialistController extends Controller
{
    public function index(Request $request, Customer $customer): JsonResponse
    {
        $this->authorize('view', $customer);

        $bindings = $customer->unitCrmSpecialists()
            ->with(['admin', 'assigner'])
            ->orderBy('organization_unit')
            ->get();

        return ApiResponse::success(CustomerUnitCrmSpecialistResource::collection($bindings));
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        $units = $customer->customerUsers()
            ->whereNotNull('organizational_unit')
            ->pluck('organizational_unit')
            ->unique()
            ->values()
            ->all();

        $data = $request->validate([
            'organization_unit' => ['required', 'string', new ValidLeadOption('organizational_unit'), Rule::in($units)],
            'admin_id' => ['nullable', 'integer', 'exists:admins,id'],
        ], [
            'organization_unit.in' => 'این واحد سازمانی برای این مشتری ثبت نشده است.',
            'organization_unit.required' => 'انتخاب واحد سازمانی الزامی است.',
            'admin_id.exists' => 'کاربر انتخاب‌شده یافت نشد.',
        ]);

        $adminId = $data['admin_id'] ?? null;

        if ($adminId !== null) {
            $admin = Admin::findOrFail($adminId);

            if (! CrmAccess::isCrmSpecialist($admin)) {
                throw ValidationException::withMessages([
                    'admin_id' => 'این کاربر کارشناس CRM نیست.',
                ]);
            }

            (new ResolveCustomerUnitCrmSpecialistAction)->execute(
                $customer->id,
                $data['organization_unit'],
                $adminId,
                $request->user()->id,
            );
        } else {
            $customer->unitCrmSpecialists()
                ->where('organization_unit', $data['organization_unit'])
                ->delete();
        }

        return $this->index($request, $customer);
    }
}
