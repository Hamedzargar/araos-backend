<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\UpdateSlaStageRequest;
use App\Http\Resources\CrmSlaStageResource;
use App\Models\CrmSlaStage;
use App\Models\LeadAssignment;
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

        // sady: اعمال فوری ساعت جدید روی تخصیص‌های فعال همان قیف
        if ($slaStage->wasChanged('deadline_hours')) {
            $hours = (int) $slaStage->deadline_hours;
            LeadAssignment::query()
                ->whereNull('released_at')
                ->where('stage', $slaStage->key)
                ->get()
                ->each(function (LeadAssignment $assignment) use ($hours) {
                    $assignedAt = $assignment->assigned_at ?? now();
                    $assignment->update([
                        'sla_minutes' => $hours * 60,
                        'deadline' => $assignedAt->copy()->addHours($hours),
                    ]);
                });
        }

        return ApiResponse::success(new CrmSlaStageResource($slaStage->fresh()));
    }
}
