<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lead\StoreLeadCategoryRequest;
use App\Http\Requests\Lead\UpdateLeadCategoryRequest;
use App\Http\Resources\LeadCategoryResource;
use App\Models\LeadCategory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class LeadCategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(
            LeadCategoryResource::collection(LeadCategory::orderBy('name')->get()),
        );
    }

    public function store(StoreLeadCategoryRequest $request): JsonResponse
    {
        $category = LeadCategory::create($request->validated() + [
            'slug' => Str::slug($request->input('name')),
        ]);

        return ApiResponse::success(['lead_category' => new LeadCategoryResource($category)], [], 201);
    }

    public function update(UpdateLeadCategoryRequest $request, LeadCategory $leadCategory): JsonResponse
    {
        $leadCategory->update($request->validated());

        return ApiResponse::success(['lead_category' => new LeadCategoryResource($leadCategory)]);
    }

    public function destroy(LeadCategory $leadCategory): JsonResponse
    {
        $leadCategory->delete();

        return ApiResponse::success(['message' => 'حذف شد']);
    }
}
