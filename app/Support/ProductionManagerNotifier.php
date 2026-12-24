<?php

namespace App\Support;

use App\Models\Admin;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;

class ProductionManagerNotifier
{
    public static function recipients(?int $actorId = null, ?int $referredTo = null): Collection
    {
        $recipients = Admin::query()
            ->when($actorId, fn ($q) => $q->where('id', '!=', $actorId))
            ->get()
            ->filter(fn (Admin $admin) => $admin->can('production.operations.manage')
                || $admin->can('production.batches.manage'));

        if ($referredTo) {
            $referred = Admin::find($referredTo);

            if ($referred && $referred->id !== $actorId) {
                $recipients->push($referred);
            }
        }

        return $recipients->unique('id')->values();
    }

    public static function send(Collection $recipients, Notification $notification): void
    {
        if ($recipients->isNotEmpty()) {
            NotificationFacade::send($recipients, $notification);
        }
    }
}
