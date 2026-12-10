<?php

namespace App\Actions\Lead;

use App\Actions\PriceInquiry\CreatePriceInquiryForProductAction;
use App\Models\LeadItem;

class SyncLeadItemPriceInquiriesAction
{
    public function execute(LeadItem $item, ?int $adminId = null): void
    {
        $action = new CreatePriceInquiryForProductAction;

        if ($item->type === 'product' && $item->product) {
            $action->execute($item->product, (int) $item->quantity, $item->id, null, $adminId);
        } elseif ($item->type === 'bundle') {
            foreach ($item->components as $component) {
                if ($component->product) {
                    $action->execute($component->product, (int) $component->quantity, $item->id, $component->id, $adminId);
                }
            }
        }
    }
}
