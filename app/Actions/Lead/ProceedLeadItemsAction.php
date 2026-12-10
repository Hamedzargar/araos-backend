<?php

namespace App\Actions\Lead;

use App\Actions\DataEntry\CreateDataEntryRequestAction;
use App\Actions\PriceInquiry\CreatePriceInquiryForProductAction;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class ProceedLeadItemsAction
{
    /**
     * Batch-create price inquiries and data entry requests for draft items.
     *
     * @return array{price_inquiries: int, data_entry_requests: int}
     */
    public function execute(Lead $lead, ?int $adminId = null): array
    {
        $inquiries = 0;
        $dataEntry = 0;

        DB::transaction(function () use ($lead, $adminId, &$inquiries, &$dataEntry) {
            $items = $lead->items()
                ->where('status', 'draft')
                ->with(['components.product', 'product'])
                ->get();

            $priceAction = new CreatePriceInquiryForProductAction;

            foreach ($items as $item) {
                if ($item->type === 'product' && $item->product) {
                    $inquiry = $priceAction->execute($item->product, (int) $item->quantity, $item->id, null, $adminId);
                    $item->update(['status' => $inquiry ? 'pending_price' : 'priced']);
                    if ($inquiry) {
                        $inquiries++;
                    }
                } elseif ($item->type === 'bundle') {
                    $pending = false;
                    foreach ($item->components as $component) {
                        if (! $component->product) {
                            continue;
                        }
                        $inquiry = $priceAction->execute($component->product, (int) $component->quantity, $item->id, $component->id, $adminId);
                        if ($inquiry) {
                            $pending = true;
                            $inquiries++;
                        }
                    }
                    $item->update(['status' => $pending ? 'pending_price' : 'priced']);
                } elseif ($item->type === 'custom_product') {
                    (new CreateDataEntryRequestAction)->execute($item, $adminId);
                    $item->update(['status' => 'awaiting_data_entry']);
                    $dataEntry++;
                }
            }
        });

        return ['price_inquiries' => $inquiries, 'data_entry_requests' => $dataEntry];
    }
}
