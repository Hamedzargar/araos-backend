<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\InputSource\StoreInputSourceRequest;
use App\Http\Requests\InputSource\UpdateInputSourceRequest;
use App\Http\Resources\InputSourceResource;
use App\Models\InputSource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InputSourceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $sources = InputSource::query()
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            InputSourceResource::collection($sources),
            ApiResponse::paginationMeta($sources),
        );
    }

    public function show(InputSource $inputSource): JsonResponse
    {
        return ApiResponse::success(new InputSourceResource($inputSource));
    }

    public function store(StoreInputSourceRequest $request): JsonResponse
    {
        $source = InputSource::create($request->validated());

        return ApiResponse::success(new InputSourceResource($source), [], 201);
    }

    public function update(UpdateInputSourceRequest $request, InputSource $inputSource): JsonResponse
    {
        $inputSource->update($request->validated());

        return ApiResponse::success(new InputSourceResource($inputSource->fresh()));
    }

    public function destroy(InputSource $inputSource): JsonResponse
    {
        $leads = $inputSource->leads()->count();

        if ($leads > 0) {
            return ApiResponse::error('resource_in_use', 'Input source is in use.', [
                'usage' => ['leads' => $leads],
            ], 409);
        }

        $inputSource->delete();

        return response()->json(null, 204);
    }
}
