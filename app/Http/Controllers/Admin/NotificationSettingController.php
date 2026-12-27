<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\UpdateNotificationSettingRequest;
use App\Http\Resources\NotificationSettingResource;
use App\Models\Role;
use App\Support\ApiResponse;
use App\Support\NotificationSettings;
use Illuminate\Http\JsonResponse;

class NotificationSettingController extends Controller
{
    public function index(NotificationSettings $settings): JsonResponse
    {
        $notifications = NotificationSettingResource::collection(
            collect($settings->all())->values()
        );

        $roles = Role::query()
            ->where('guard_name', 'admin-api')
            ->whereNull('team_id')
            ->orderBy('name')
            ->get(['name', 'label'])
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'label' => $role->label,
            ])
            ->values();

        return ApiResponse::success([
            'notifications' => $notifications,
            'roles' => $roles,
        ]);
    }

    public function update(
        UpdateNotificationSettingRequest $request,
        string $key,
        NotificationSettings $settings,
    ): JsonResponse {
        if ($settings->get($key) === null) {
            return ApiResponse::error('not_found', 'Notification setting not found.', [], 404);
        }

        $data = $request->validated();

        $setting = $settings->update(
            $key,
            array_key_exists('enabled', $data) ? (bool) $data['enabled'] : null,
            array_key_exists('roles', $data),
            $data['roles'] ?? null,
        );

        return ApiResponse::success(new NotificationSettingResource($setting));
    }
}
