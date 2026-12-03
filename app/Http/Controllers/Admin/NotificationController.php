<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Rules\BooleanInput;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin notification panel (ERP, own admin only).
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread' => ['sometimes', new BooleanInput],
            'seen' => ['sometimes', new BooleanInput],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = $this->baseQuery($request);

        $notifications = $query
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 15));

        return ApiResponse::success(
            NotificationResource::collection($notifications),
            ApiResponse::paginationMeta($notifications),
        );
    }

    public function unreadCount(Request $request): JsonResponse
    {
        $count = $request->user()->notifications()->whereNull('read_at')->count();

        return ApiResponse::success(['count' => $count]);
    }

    public function markSeen(Request $request, string $notification): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);

        $notification->forceFill(['seen_at' => $notification->seen_at ?? now()])->save();

        return ApiResponse::success(new NotificationResource($notification->fresh()));
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);

        $notification->forceFill([
            'seen_at' => $notification->seen_at ?? now(),
            'read_at' => $notification->read_at ?? now(),
        ])->save();

        return ApiResponse::success(new NotificationResource($notification->fresh()));
    }

    public function readAll(Request $request): JsonResponse
    {
        $now = now();

        $updated = $request->user()->notifications()
            ->whereNull('read_at')
            ->update([
                'read_at' => $now,
                'seen_at' => DB::raw("COALESCE(seen_at, '{$now}')"),
            ]);

        return ApiResponse::success(['updated' => $updated]);
    }

    public function destroy(Request $request, string $notification): JsonResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);

        $notification->delete();

        return ApiResponse::success(null);
    }

    /**
     * Base query scoped to the authenticated admin with optional filters.
     */
    protected function baseQuery(Request $request): Builder
    {
        $query = $request->user()->notifications()->getQuery();

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        if ($request->has('seen')) {
            if ($request->boolean('seen')) {
                $query->whereNotNull('seen_at');
            } else {
                $query->whereNull('seen_at');
            }
        }

        return $query;
    }
}
