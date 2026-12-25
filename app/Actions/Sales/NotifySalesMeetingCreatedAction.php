<?php

namespace App\Actions\Sales;

use App\Models\Admin;
use App\Models\SalesMeeting;
use App\Notifications\SalesMeetingCreatedNotification;

class NotifySalesMeetingCreatedAction
{
    public function execute(SalesMeeting $meeting, ?Admin $actor = null): void
    {
        $meeting->loadMissing(['lead.customer', 'expert']);

        $expert = $meeting->expert;

        if (! $expert || ($actor && $expert->id === $actor->id)) {
            return;
        }

        $expert->notify(new SalesMeetingCreatedNotification($meeting, $actor));
    }
}
