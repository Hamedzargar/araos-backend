<?php

namespace App\Listeners;

use App\Events\SupplierGoodsDetached;
use App\Models\Admin;
use App\Models\Product;
use App\Support\NotificationCatalog;
use App\Support\Notifier;

/**
 * Notifies the supplier's assigned admin and supply managers when a product is
 * detached from a supplier. The actor is excluded (rule 6).
 */
class SupplierGoodsDetachedNotifyListener extends NotifyListener
{
    public function handle(SupplierGoodsDetached $event): void
    {
        $supplier = $event->subject;
        $productId = (int) ($event->metadata['product_id'] ?? 0);
        $product = Product::find($productId);

        if (! $supplier || ! $product) {
            return;
        }

        $actor = $event->actor instanceof Admin ? $event->actor : null;
        $notification = NotificationCatalog::productDetachedFromSupplier($supplier, $product, $actor);

        $recipients = Notifier::withPermission('supply.manager', 'supply.printed-manager');

        if ($supplier->assigned_admin_id) {
            $assigned = Admin::find($supplier->assigned_admin_id);

            if ($assigned) {
                $recipients->push($assigned);
            }
        }

        Notifier::toAdmins($recipients, $notification, $actor);
    }
}
