<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Crm\RecordHappyCallAssignmentAction;
use App\Actions\Crm\ResolveCustomerUnitCrmSpecialistAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\HappyCallResource;
use App\Models\Admin;
use App\Models\HappyCall;
use App\Support\ApiResponse;
use App\Support\CrmAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class HappyCallController extends Controller
{
    public function managerIndex(Request $request): JsonResponse
    {
        // sady: جست‌وجو و مرتب‌سازی سمت سرور برای جدول مدیر CRM
        $sortBy = in_array($request->input('sort_by'), ['id', 'created_at'], true)
            ? $request->input('sort_by')
            : 'id';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';

        $query = HappyCall::query()
            ->whereNull('crm_specialist_id')
            // sady: فقط هپی‌کال‌هایی که زمان ورودشان به CRM رسیده در لیست مدیر نمایش داده شوند
            ->where(fn ($q) => $q->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->whereHas('invoice', fn ($q) => $q->whereNull('qualification_completed_at'))
            ->when($request->filled('search'), function ($q) use ($request) {
                $search = $request->input('search');
                $q->where(function ($q) use ($search) {
                    $q->whereHas('customer', fn ($c) => $c
                        ->where('legal_name', 'like', "%{$search}%")
                        ->orWhere('trade_name', 'like', "%{$search}%"))
                        ->orWhereHas('invoice', fn ($i) => $i
                            ->whereRaw('CAST(id AS TEXT) LIKE ?', ["%{$search}%"])
                            ->orWhereHas('customerDelivery', fn ($d) => $d->where('receiver_name', 'like', "%{$search}%")));
                });
            })
            ->with(['invoice.customerDelivery', 'customer', 'crmSpecialist', 'assigner'])
            ->orderBy($sortBy, $sortDir);

        $calls = $query->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            HappyCallResource::collection($calls),
            ApiResponse::paginationMeta($calls),
        );
    }

    public function assign(Request $request, HappyCall $happyCall): JsonResponse
    {
        $data = $request->validate([
            'crm_specialist_id' => ['required', 'integer', 'exists:admins,id'],
        ]);

        $happyCall->loadMissing('invoice');

        if ($happyCall->invoice?->qualification_completed_at !== null) {
            throw ValidationException::withMessages([
                'happy_call' => 'این سفارش قبلاً ارزیابی شده است.',
            ]);
        }

        // sady: قبل از رسیدن زمان ورود به CRM امکان تخصیص وجود ندارد
        if ($happyCall->available_at !== null && $happyCall->available_at->isFuture()) {
            throw ValidationException::withMessages([
                'happy_call' => 'هنوز زمان ورود این سفارش به صف ارزیابی CRM نرسیده است.',
            ]);
        }

        $specialist = Admin::findOrFail($data['crm_specialist_id']);

        if (! CrmAccess::isCrmSpecialist($specialist)) {
            throw ValidationException::withMessages([
                'crm_specialist_id' => 'کاربر انتخاب‌شده کارشناس CRM نیست.',
            ]);
        }

        $happyCall->update([
            'crm_specialist_id' => $specialist->id,
            'assigned_by' => $request->user()->id,
            'assigned_at' => now(),
            'notified_at' => now(),
        ]);

        if ($happyCall->customer_id !== null && $happyCall->organization_unit !== null) {
            (new ResolveCustomerUnitCrmSpecialistAction)->execute(
                (int) $happyCall->customer_id,
                $happyCall->organization_unit,
                $specialist->id,
                $request->user()->id,
            );
        }

        $happyCall->refresh();
        (new RecordHappyCallAssignmentAction)->assigned($happyCall, $specialist, $request->user());

        return ApiResponse::success(
            new HappyCallResource($happyCall->fresh(['invoice.customerDelivery', 'customer', 'crmSpecialist', 'assigner'])),
        );
    }
}
