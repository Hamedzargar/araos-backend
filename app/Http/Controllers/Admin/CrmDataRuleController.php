<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\UpdateDataRuleRequest;
use App\Http\Resources\CrmDataRuleResource;
use App\Models\CrmDataRule;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CrmDataRuleController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(
            CrmDataRuleResource::collection(CrmDataRule::orderBy('id')->get())
        );
    }

    public function update(UpdateDataRuleRequest $request, CrmDataRule $dataRule): JsonResponse
    {
        $dataRule->update($request->validated());

        return ApiResponse::success(new CrmDataRuleResource($dataRule->fresh()));
    }
}
