<?php

namespace App\Actions\PriceInquiry;

use App\Enums\ProductType;
use App\Models\Admin;
use App\Models\PriceInquiryRequest;
use App\Models\Supplier;
use App\Support\NotificationCatalog;
use App\Support\Notifier;
use Illuminate\Validation\ValidationException;

class AttachPriceInquirySupplierAction
{
    public function execute(PriceInquiryRequest $request, Supplier $supplier, ?int $adminId = null): void
    {
        $product = $request->product;

        if (! $product) {
            return;
        }

        if ($product->product_type === ProductType::Printed && ! $supplier->is_printed_only) {
            throw ValidationException::withMessages([
                'supplier_id' => 'برای کالای چاپی فقط تامین‌کننده چاپی قابل انتخاب است.',
            ]);
        }

        if (! $product->suppliers()->whereKey($supplier->id)->exists()) {
            $product->suppliers()->attach($supplier->id, [
                'is_primary' => false,
                'inquiries_enabled' => false,
            ]);
        }

        $request->quotes()->firstOrCreate(
            ['supplier_id' => $supplier->id],
            ['created_by' => $adminId],
        );

        $actor = $adminId ? Admin::find($adminId) : Notifier::actor();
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
            NotificationCatalog::priceInquirySupplierChanged($request, $supplier, 'attached', $actor),
            $actor,
        );
    }
}
