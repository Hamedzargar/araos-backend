<?php

namespace App\Actions\DataEntry;

use App\Actions\PriceInquiry\CreatePriceInquiryForProductAction;
use App\Models\DataEntryRequest;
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

            return $request->fresh(['product', 'leadItem']);
        });
    }
}
