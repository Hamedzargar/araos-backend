<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Coupon\CreateCouponAction;
use App\Actions\Coupon\ReturnCouponAction;
use App\Actions\Coupon\UpdateCouponAction;
use App\Actions\Coupon\UseCouponAction;
use App\Enums\CouponStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coupon\StoreCouponRequest;
use App\Http\Requests\Coupon\UpdateCouponRequest;
use App\Http\Requests\Coupon\UseCouponRequest;
use App\Http\Resources\CouponResource;
use App\Models\Coupon;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::enum(CouponStatus::class)],
            'invoice_id' => ['nullable', 'integer', 'exists:invoices,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $coupons = Coupon::query()
            ->with(['budget', 'invoice', 'customer'])
            ->when(isset($data['status']), fn ($q) => $q->where('status', $data['status']))
            ->when(isset($data['invoice_id']), fn ($q) => $q->where('invoice_id', (int) $data['invoice_id']))
            ->when(isset($data['customer_id']), fn ($q) => $q->where('customer_id', (int) $data['customer_id']))
            ->when(isset($data['search']), fn ($q) => $q->where(
                fn ($search) => $search
                    ->where('code', 'like', "%{$data['search']}%")
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->where('pre_invoice_code', 'like', "%{$data['search']}%")->orWhereRaw('CAST(id AS TEXT) LIKE ?', ["%{$data['search']}%"]))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('legal_name', 'like', "%{$data['search']}%"))
            ))
            ->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 20));

        return CouponResource::collection($coupons);
    }

    public function show(Coupon $coupon): JsonResponse
    {
        return ApiResponse::success([
            'coupon' => new CouponResource($coupon->load(['budget', 'invoice', 'customer'])),
        ]);
    }

    public function store(StoreCouponRequest $request): JsonResponse
    {
        $coupon = (new CreateCouponAction)->execute(
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'coupon' => new CouponResource($coupon->load(['budget', 'invoice', 'customer'])),
        ]);
    }

    public function update(UpdateCouponRequest $request, Coupon $coupon): JsonResponse
    {
        $coupon = (new UpdateCouponAction)->execute($coupon, $request->validated());

        return ApiResponse::success([
            'coupon' => new CouponResource($coupon->load(['budget', 'invoice', 'customer'])),
        ]);
    }

    public function destroy(Coupon $coupon): JsonResponse
    {
        if ($coupon->status !== CouponStatus::Unused) {
            throw ValidationException::withMessages([
                'coupon' => 'فقط کوپن استفاده‌نشده قابل حذف است.',
            ]);
        }

        $coupon = (new ReturnCouponAction)->execute($coupon);

        return ApiResponse::success([
            'coupon' => new CouponResource($coupon->load(['budget', 'invoice', 'customer'])),
        ]);
    }

    public function use(UseCouponRequest $request, Coupon $coupon): JsonResponse
    {
        $coupon = (new UseCouponAction)->execute($coupon, $request->validated());

        return ApiResponse::success([
            'coupon' => new CouponResource($coupon->load(['budget', 'invoice', 'customer'])),
        ]);
    }
}
