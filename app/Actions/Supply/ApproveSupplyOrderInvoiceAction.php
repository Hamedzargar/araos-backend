<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;
use Illuminate\Validation\ValidationException;

class ApproveSupplyOrderInvoiceAction
{
    public function execute(SupplyOrder $order, ?int $adminId = null): SupplyOrder
    {
        if ($order->invoice_media_id === null) {
            throw ValidationException::withMessages([
                'invoice' => 'فاکتور باید ابتدا بارگذاری شده باشد.',
            ]);
        }

        if ($order->supplier_invoice_approved_at !== null) {
            return $order->fresh();
        }

        $order->update([
            'supplier_invoice_approved_at' => now(),
            'supplier_invoice_approved_by' => $adminId,
        ]);

        $order->syncFinalSettlementStage();

        return $order->fresh();
    }
}
