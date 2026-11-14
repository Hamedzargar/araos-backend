<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Production\BuildProductionMonitoringAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Production\ProductionMonitoringRequest;
use App\Support\ApiResponse;
use App\Support\JalaliDate;
use Illuminate\Http\JsonResponse;

class ProductionMonitoringController extends Controller
{
    public function show(
        ProductionMonitoringRequest $request,
        BuildProductionMonitoringAction $action,
    ): JsonResponse {
        $data = $request->validated();

        return ApiResponse::success($action->execute(
            isset($data['date']) ? JalaliDate::parseDateInput($data['date']) : null,
            isset($data['shift']) ? (int) $data['shift'] : null,
            isset($data['production_line']) ? (int) $data['production_line'] : null,
            isset($data['slot_id']) ? (int) $data['slot_id'] : null,
        ));
    }
}
