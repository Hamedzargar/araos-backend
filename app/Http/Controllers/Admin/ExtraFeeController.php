<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExtraFee\StoreExtraFeeRequest;
use App\Http\Requests\ExtraFee\UpdateExtraFeeRequest;
use App\Http\Resources\ExtraFeeResource;
use App\Models\ExtraFee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ExtraFeeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ExtraFee::class);

        $fees = $this->scopeFor(ExtraFee::query(), ExtraFee::class)
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->when($request->filled('visibility'), fn ($q) => $q->where('visibility', $request->visibility))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ExtraFeeResource::collection($fees);
    }

    public function store(StoreExtraFeeRequest $request): JsonResponse
    {
        $this->authorize('create', ExtraFee::class);

        $fee = ExtraFee::create($request->validated());

        return response()->json([
            'message' => 'هزینه اضافه ایجاد شد',
            'fee' => new ExtraFeeResource($fee),
        ], 201);
    }

    public function update(UpdateExtraFeeRequest $request, ExtraFee $fee): JsonResponse
    {
        $this->authorize('update', $fee);

        $fee->update($request->validated());

        return response()->json([
            'message' => 'هزینه اضافه به‌روزرسانی شد',
            'fee' => new ExtraFeeResource($fee),
        ]);
    }

    public function destroy(ExtraFee $fee): JsonResponse
    {
        $this->authorize('delete', $fee);

        $fee->delete();

        return response()->json(['message' => 'هزینه اضافه حذف شد']);
    }
}
