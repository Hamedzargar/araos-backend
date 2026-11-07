<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\ResolveProductionScrapRequestAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductionScrapRequestResource;
use App\Models\ProductionScrapRequest;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductionScrapRequestController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $scrapRequests = ProductionScrapRequest::query()
            ->with(ProductionScrapRequestResource::relations())
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('production_batch_id'), fn ($q) => $q->where('production_batch_id', $request->integer('production_batch_id')))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ProductionScrapRequestResource::collection($scrapRequests);
    }

    public function show(ProductionScrapRequest $scrapRequest): JsonResponse
    {
        return ApiResponse::success([
            'scrap_request' => new ProductionScrapRequestResource($scrapRequest->load(ProductionScrapRequestResource::relations())),
        ]);
    }

    public function resolve(ProductionScrapRequest $scrapRequest): JsonResponse
    {
        $resolved = (new ResolveProductionScrapRequestAction)->execute(
            $scrapRequest,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'scrap_request' => new ProductionScrapRequestResource($resolved->load(ProductionScrapRequestResource::relations())),
        ]);
    }
}
