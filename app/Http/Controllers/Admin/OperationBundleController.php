<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Bundle\RecalculateBundlePriceAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Bundle\UpdateOperationBundleRequest;
use App\Http\Resources\OperationBundleDetailResource;
use App\Http\Resources\OperationBundleResource;
use App\Models\Bundle;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OperationBundleController extends Controller
{
    /**
     * Bundles for the operation/completion part.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $bundles = Bundle::query()
            ->where('is_archived', false)
            ->with(['bundleCategory', 'bomItems.product.suppliers'])
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->filled('bundle_category_id'), fn ($q) => $q->where('bundle_category_id', $request->integer('bundle_category_id')))
            ->when($request->filled('status'), fn ($q) => $this->filterByStatus($q, (string) $request->input('status')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return OperationBundleResource::collection($bundles);
    }

    public function show(Bundle $bundle): JsonResponse
    {
        return response()->json([
            'bundle' => new OperationBundleDetailResource($bundle),
        ]);
    }

    public function update(UpdateOperationBundleRequest $request, Bundle $bundle): JsonResponse
    {
        $bundle->update($request->validated());

        $bundle = (new RecalculateBundlePriceAction)->execute($bundle);

        return response()->json([
            'message' => 'اطلاعات عملیات محصول ذخیره شد',
            'bundle' => new OperationBundleDetailResource($bundle),
        ]);
    }

    /**
     * sady: شمارش محصولات عملیات به تفکیک وضعیت برای کارت‌های بالای صفحه.
     */
    public function stats(): JsonResponse
    {
        $base = Bundle::query()->where('is_archived', false);

        $total = (clone $base)->count();
        $completed = (clone $base)
            ->whereNotNull('assemble_time')
            ->whereNotNull('extra_fees')
            ->count();

        return ApiResponse::success([
            'total' => $total,
            'pending' => $total - $completed,
            'completed' => $completed,
        ]);
    }

    protected function filterByStatus(Builder $query, string $status): Builder
    {
        return match ($status) {
            'completed' => $query->whereNotNull('assemble_time')->whereNotNull('extra_fees'),
            'pending' => $query->where(fn ($q) => $q->whereNull('assemble_time')->orWhereNull('extra_fees')),
            default => $query,
        };
    }
}
