<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ShowroomSlot\StoreShowroomRuleRequest;
use App\Http\Requests\ShowroomSlot\UpdateShowroomRuleRequest;
use App\Http\Requests\ShowroomSlot\UpdateShowroomWeekdayHoursRequest;
use App\Http\Resources\ShowroomRuleResource;
use App\Http\Resources\ShowroomWeekdayHourResource;
use App\Models\ShowroomRule;
use App\Models\ShowroomWeekdayHour;
use App\Support\ApiResponse;
use App\Support\ShowroomScheduleGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class ShowroomScheduleController extends Controller
{
    public function weeklyHours(): JsonResponse
    {
        return ApiResponse::success(
            ShowroomWeekdayHourResource::collection(ShowroomWeekdayHour::orderBy('weekday')->get())
        );
    }

    public function updateWeeklyHours(UpdateShowroomWeekdayHoursRequest $request): JsonResponse
    {
        foreach ($request->validated()['days'] as $day) {
            ShowroomWeekdayHour::updateOrCreate(
                ['weekday' => $day['weekday']],
                [
                    'is_open' => $day['is_open'],
                    'start_time' => $day['start_time'] ?? null,
                    'end_time' => $day['end_time'] ?? null,
                ]
            );
        }

        (new ShowroomScheduleGenerator)->generate();

        return ApiResponse::success(
            ShowroomWeekdayHourResource::collection(ShowroomWeekdayHour::orderBy('weekday')->get())
        );
    }

    public function rules(): JsonResponse
    {
        return ApiResponse::success(
            ShowroomRuleResource::collection(ShowroomRule::orderByDesc('priority')->orderByDesc('id')->get())
        );
    }

    public function storeRule(StoreShowroomRuleRequest $request): JsonResponse
    {
        $rule = ShowroomRule::create($request->validated());

        (new ShowroomScheduleGenerator)->generate();

        return ApiResponse::success(new ShowroomRuleResource($rule));
    }

    public function updateRule(UpdateShowroomRuleRequest $request, ShowroomRule $rule): JsonResponse
    {
        $rule->update($request->validated());

        (new ShowroomScheduleGenerator)->generate();

        return ApiResponse::success(new ShowroomRuleResource($rule->fresh()));
    }

    public function destroyRule(ShowroomRule $rule): Response
    {
        $rule->delete();

        (new ShowroomScheduleGenerator)->generate();

        return response()->noContent();
    }
}
