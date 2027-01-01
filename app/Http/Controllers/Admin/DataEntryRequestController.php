<?php

namespace App\Http\Controllers\Admin;

use App\Actions\DataEntry\AssignDataEntryProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\DataEntry\AssignDataEntryProductRequest;
use App\Http\Requests\DataEntry\CancelDataEntryRequestRequest;
use App\Http\Resources\DataEntryRequestResource;
use App\Models\DataEntryRequest;
use App\Support\ApiResponse;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DataEntryRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $requests = DataEntryRequest::query()
            ->with(['product', 'leadItem', 'assignee', 'photo'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', "%{$request->search}%"))
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            DataEntryRequestResource::collection($requests),
            ApiResponse::paginationMeta($requests),
        );
    }

    public function show(DataEntryRequest $dataEntryRequest): JsonResponse
    {
        return ApiResponse::success([
            'data_entry_request' => new DataEntryRequestResource(
                $dataEntryRequest->load(['product', 'leadItem', 'assignee', 'photo']),
            ),
        ]);
    }

    public function assign(AssignDataEntryProductRequest $request, DataEntryRequest $dataEntryRequest): JsonResponse
    {
        $updated = (new AssignDataEntryProductAction)->execute(
            $dataEntryRequest,
            $request->integer('product_id'),
            auth('admin-api')->id(),
        );

        return ApiResponse::success(['data_entry_request' => new DataEntryRequestResource($updated)]);
    }

    public function cancel(CancelDataEntryRequestRequest $request, DataEntryRequest $dataEntryRequest): JsonResponse
    {
        $data = $request->validated();

        $dataEntryRequest->update(array_filter([
            'status' => 'cancelled',
            'cancellation_notes' => $data['cancellation_notes'] ?? null,
        ], fn ($value) => $value !== null));

        $actor = Notifier::actor();
        $recipients = Notifier::withPermission('data-entry-requests.manage');

        if ($dataEntryRequest->creator) {
            $recipients->push($dataEntryRequest->creator);
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::dataEntryRequestFinished($dataEntryRequest, 'cancelled', $actor),
            $actor,
        );

        return ApiResponse::success(['data_entry_request' => new DataEntryRequestResource($dataEntryRequest)]);
    }
}
