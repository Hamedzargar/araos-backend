<?php

namespace App\Actions\DataEntry;

use App\Actions\PriceInquiry\CreatePriceInquiryForProductAction;
use App\Models\Admin;
use App\Models\DataEntryRequest;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

class AssignDataEntryProductAction
{
    public function execute(DataEntryRequest $request, int $productId, int $adminId): DataEntryRequest
    {
        return DB::transaction(function () use ($request, $productId, $adminId) {
            $request->update([
                'product_id' => $productId,
                'assigned_to' => $adminId,
                'status' => 'done',
            ]);

            $item = $request->leadItem;

            if ($item) {
                $inquiry = (new CreatePriceInquiryForProductAction)->execute(
                    $request->product,
                    (int) $request->quantity,
                    $item->id,
                    null,
                    $adminId,
                );

                $item->update(['status' => $inquiry ? 'awaiting_supply_price' : 'priced']);
            }

            $actor = Admin::find($adminId);
            $recipients = Notifier::withPermission('data-entry-requests.manage');

            if ($request->creator) {
                $recipients->push($request->creator);
            }

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::dataEntryRequestAssigned($request, $actor),
                $actor,
            );

            Notifier::toAdmins(
                $recipients,
                NotificationCatalog::dataEntryRequestFinished($request, 'done', $actor),
                $actor,
            );

            return $request->fresh(['product', 'leadItem']);
        });
    }
}
