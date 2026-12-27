<?php

namespace App\Actions\Lead;

use App\Actions\DataEntry\CreateDataEntryRequestAction;
use App\Actions\PriceInquiry\CreatePriceInquiryForProductAction;
use App\Models\LeadItem;

class SyncLeadItemPriceInquiriesAction
{
    public function execute(LeadItem $item, ?int $adminId = null): void
    {
        $action = new CreatePriceInquiryForProductAction;

        // sady: استعلام تک‌آیتمی از لیست علاقمندی + به‌روزرسانی وضعیت آیتم
        if ($item->type === 'product' && $item->product) {
            $inquiry = $action->execute($item->product, (int) $item->quantity, $item->id, null, $adminId);
            $item->update(['status' => $inquiry ? 'pending_price' : 'priced']);
        } elseif ($item->type === 'bundle') {
            $pending = false;
            foreach ($item->components as $component) {
                if (! $component->product) {
                    continue;
                }
                $inquiry = $action->execute($component->product, (int) $component->quantity, $item->id, $component->id, $adminId);
                if ($inquiry) {
                    $pending = true;
                }
            }
            $item->update(['status' => $pending ? 'pending_price' : 'priced']);
        } elseif ($item->type === 'custom_product') {
            // sady: کالای سفارشی با استعلام به کارتابل ورود اطلاعات می‌رود
            (new CreateDataEntryRequestAction)->execute($item, $adminId);
            $item->update(['status' => 'awaiting_data_entry']);
        }
    }
}
