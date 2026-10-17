<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\UpdateSlaStageRequest;
use App\Http\Resources\CrmSlaStageResource;
use App\Models\CrmSlaStage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CrmSlaStageController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(
            CrmSlaStageResource::collection(CrmSlaStage::orderBy('id')->get())
        );
    }

    public function update(UpdateSlaStageRequest $request, CrmSlaStage $slaStage): JsonResponse
    {
        $slaStage->update($request->validated());

        return ApiResponse::success(new CrmSlaStageResource($slaStage->fresh()));
    }
}
