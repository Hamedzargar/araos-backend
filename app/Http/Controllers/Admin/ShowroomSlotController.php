<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Showroom\GetShowroomAvailabilityAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShowroomSlot\ShowroomAvailabilityRequest;
use App\Http\Requests\ShowroomSlot\StoreShowroomSlotRequest;
use App\Http\Requests\ShowroomSlot\UpdateShowroomSlotRequest;
use App\Http\Resources\ShowroomAvailabilityDayResource;
use App\Http\Resources\ShowroomSlotResource;
use App\Models\ShowroomSlot;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShowroomSlotController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $slots = ShowroomSlot::query()
            ->when($request->filled('date'), fn ($q) => $q->where('date', $request->input('date')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->orderBy('date')
            ->orderBy('start_time')
            ->paginate($request->integer('per_page', 50));

        return ApiResponse::success(
            ShowroomSlotResource::collection($slots),
            ApiResponse::paginationMeta($slots)
        );
    }

    public function availability(ShowroomAvailabilityRequest $request): JsonResponse
    {
        $days = (new GetShowroomAvailabilityAction)->execute(
            $request->input('from'),
            $request->integer('days', 30),
        );

        return ApiResponse::success(ShowroomAvailabilityDayResource::collection($days));
    }

    public function store(StoreShowroomSlotRequest $request): JsonResponse
    {
        $slot = ShowroomSlot::create($request->validated());

        return ApiResponse::success(new ShowroomSlotResource($slot));
    }

    public function update(UpdateShowroomSlotRequest $request, ShowroomSlot $showroomSlot): JsonResponse
    {
        $showroomSlot->update($request->validated());

        return ApiResponse::success(new ShowroomSlotResource($showroomSlot->fresh()));
    }

    public function destroy(ShowroomSlot $showroomSlot): Response
    {
        $showroomSlot->delete();

        return response()->noContent();
    }
}
