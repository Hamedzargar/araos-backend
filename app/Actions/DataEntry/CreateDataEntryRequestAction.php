<?php

namespace App\Actions\DataEntry;

use App\Models\DataEntryRequest;
use App\Models\LeadItem;

class CreateDataEntryRequestAction
{
    public function execute(LeadItem $item, ?int $adminId = null): DataEntryRequest
    {
        return DataEntryRequest::firstOrCreate(
            ['lead_item_id' => $item->id],
            [
                'lead_id' => $item->lead_id,
                'name' => $item->custom_name ?? 'محصول سفارشی',
                'photo_media_id' => $item->custom_photo_media_id,
                'quantity' => $item->quantity,
                'status' => 'pending',
                'created_by' => $adminId,
            ],
        );
    }
}
