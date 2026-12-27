<?php

namespace App\Actions\PriceInquiry;

use App\Models\Admin;
use App\Models\PriceInquiryRequest;
use App\Models\Supplier;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

class DetachPriceInquirySupplierAction
{
    public function execute(PriceInquiryRequest $request, Supplier $supplier): void
    {
        $product = $request->product;

        if (! $product) {
            return;
        }

        $product->suppliers()->detach($supplier->id);

        $request->quotes()->where('supplier_id', $supplier->id)->delete();

        $actor = Notifier::actor();
        $recipients = Notifier::withPermission(
            'supply.officer',
            'supply.printed-officer',
            'supply.manager',
            'supply.printed-manager',
        );

        if ($supplier->assigned_admin_id) {
            $recipients->push(Admin::find($supplier->assigned_admin_id));
        }

        Notifier::toAdmins(
            $recipients,
            NotificationCatalog::priceInquirySupplierChanged($request, $supplier, 'detached', $actor),
            $actor,
        );
    }
}
