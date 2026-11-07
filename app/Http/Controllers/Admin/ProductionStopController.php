<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\HaltProductionAction;
use App\Actions\Production\ResumeProductionAction;
use App\Enums\ProductionStopStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\HaltProductionRequest;
use App\Http\Resources\ProductionStopResource;
use App\Models\ProductionStop;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProductionStopController extends Controller
{
    public function active(): JsonResponse
    {
        $stop = ProductionStop::query()
            ->where('status', ProductionStopStatus::Active->value)
            ->with($this->relations())
            ->withCount('batches')
            ->first();

        return ApiResponse::success([
            'stop' => $stop ? new ProductionStopResource($stop) : null,
        ]);
    }

    public function stop(HaltProductionRequest $request): JsonResponse
    {
        $stop = (new HaltProductionAction)->execute(
            $request->validated(),
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'stop' => new ProductionStopResource(
                $stop->load($this->relations())->loadCount('batches'),
            ),
        ]);
    }

    public function resume(ProductionStop $productionStop): JsonResponse
    {
        $stop = (new ResumeProductionAction)->execute(
            $productionStop,
            auth('admin-api')->id(),
        );

        return ApiResponse::success([
            'stop' => new ProductionStopResource(
                $stop->load($this->relations())->loadCount('batches'),
            ),
        ]);
    }

    protected function relations(): array
    {
        return [
            'reason',
            'stopper',
            'resumer',
            'referredTo',
            'batches.invoiceItem.bundle',
        ];
    }
}
