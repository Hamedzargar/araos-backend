<?php

namespace App\Actions\DataEntry;

use App\Models\Admin;
use App\Models\DataEntryRequest;
use App\Models\LeadItem;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class CreateDataEntryRequestAction
{
    public function execute(LeadItem $item, ?int $adminId = null): DataEntryRequest
    {
        $request = DataEntryRequest::firstOrCreate(
            ['lead_item_id' => $item->id],
            [
                'lead_id' => $item->lead_id,
                'name' => $item->custom_name ?? '????? ??????',
                'photo_media_id' => $item->custom_photo_media_id,
                'quantity' => $item->quantity,
                'status' => 'pending',
                'created_by' => $adminId,
            ],
        );

        if ($request->wasRecentlyCreated) {
            $actor = $adminId ? Admin::find($adminId) : Notifier::actor();

            Notifier::toAdmins(
                Notifier::withPermission('data-entry-requests.view', 'data-entry-requests.manage'),
                NotificationCatalog::dataEntryRequestCreated($request, $actor),
                $actor,
            );
        }

        return $request;
    }
}
