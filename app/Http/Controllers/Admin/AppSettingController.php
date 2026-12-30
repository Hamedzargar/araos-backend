<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAppSettingRequest;
use App\Http\Requests\Settings\UpdateAppSettingsRequest;
use App\Support\ApiResponse;
use App\Support\AppSettings;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use App\Support\ShowroomScheduleGenerator;
use Illuminate\Http\JsonResponse;

class AppSettingController extends Controller
{
    public function index(): JsonResponse
    {
        $groups = [];

        foreach (array_keys(config('settings', [])) as $group) {
            $groups[] = $this->groupPayload($group);
        }

        return ApiResponse::success(['groups' => $groups]);
    }

    public function show(string $group): JsonResponse
    {
        if (! config("settings.{$group}")) {
            return ApiResponse::error('not_found', 'Settings group not found.', [], 404);
        }

        return ApiResponse::success($this->groupPayload($group));
    }

    public function updateGroup(UpdateAppSettingsRequest $request, string $group): JsonResponse
    {
        if (! config("settings.{$group}")) {
            return ApiResponse::error('not_found', 'Settings group not found.', [], 404);
        }

        app(AppSettings::class)->setMany($group, $request->validated()['settings'] ?? []);
        $this->regenerateShowroomSlots($group);

        $this->notifySettingsChanged($group);

        return ApiResponse::success($this->groupPayload($group));
    }

    public function updateKey(UpdateAppSettingRequest $request, string $group, string $key): JsonResponse
    {
        $definition = config("settings.{$group}.settings.{$key}");

        if (! $definition) {
            return ApiResponse::error('not_found', 'Setting not found.', [], 404);
        }

        $settings = app(AppSettings::class);
        $settings->set("{$group}.{$key}", $request->validated()['value']);
        $this->regenerateShowroomSlots($group);

        $this->notifySettingsChanged($group);

        return ApiResponse::success([
            'key' => $key,
            'label' => $definition['label'],
            'type' => $definition['type'],
            'value' => $settings->get("{$group}.{$key}"),
            'default' => $definition['default'],
        ]);
    }

    public function reset(string $group): JsonResponse
    {
        if (! config("settings.{$group}")) {
            return ApiResponse::error('not_found', 'Settings group not found.', [], 404);
        }

        app(AppSettings::class)->reset($group);
        $this->regenerateShowroomSlots($group);

        $actor = Notifier::actor();
        Notifier::toAdmins(
            Notifier::withPermission('settings.manage'),
            NotificationCatalog::settingsReset($group, $actor),
            $actor,
        );

        return ApiResponse::success($this->groupPayload($group));
    }

    /**
     * sady: تغییر تنظیمات شوروم (مدت اسلات / افق تولید) باید اسلات‌های
     * ساخته‌شده را فوراً بازتولید کند تا مقدار جدید در دسترس‌بودن دیده شود.
     */
    private function regenerateShowroomSlots(string $group): void
    {
        if ($group === 'showroom') {
            (new ShowroomScheduleGenerator)->generate();
        }
    }

    private function notifySettingsChanged(string $group): void
    {
        $actor = Notifier::actor();
        Notifier::toAdmins(
            Notifier::withPermission('settings.manage'),
            NotificationCatalog::settingsChanged($group, $actor),
            $actor,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function groupPayload(string $group): array
    {
        $catalog = config("settings.{$group}");
        $values = app(AppSettings::class)->group($group);
        $settings = [];

        foreach ($catalog['settings'] as $key => $definition) {
            $settings[] = [
                'key' => $key,
                'label' => $definition['label'],
                'type' => $definition['type'],
                'value' => $values[$key] ?? $definition['default'],
                'default' => $definition['default'],
            ];
        }

        return [
            'key' => $group,
            'label' => $catalog['label'],
            'settings' => $settings,
        ];
    }
}
