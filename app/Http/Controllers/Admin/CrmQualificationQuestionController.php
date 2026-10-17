<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\StoreQualificationQuestionRequest;
use App\Http\Requests\Crm\UpdateQualificationQuestionRequest;
use App\Http\Resources\CrmQualificationQuestionResource;
use App\Models\CrmQualificationQuestion;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class CrmQualificationQuestionController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success(
            CrmQualificationQuestionResource::collection(
                CrmQualificationQuestion::orderBy('id')->get()
            )
        );
    }

    public function store(StoreQualificationQuestionRequest $request): JsonResponse
    {
        $question = CrmQualificationQuestion::create($request->validated());

        return ApiResponse::success(new CrmQualificationQuestionResource($question));
    }

    public function update(UpdateQualificationQuestionRequest $request, CrmQualificationQuestion $qualificationQuestion): JsonResponse
    {
        $qualificationQuestion->update($request->validated());

        return ApiResponse::success(new CrmQualificationQuestionResource($qualificationQuestion->fresh()));
    }

    public function destroy(CrmQualificationQuestion $qualificationQuestion): Response
    {
        $qualificationQuestion->delete();

        return response()->noContent();
    }
}
