<?php

namespace App\Actions\Crm;

use App\Actions\Lead\CreateLeadItemAction;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetLeadProductsAction
{
    /**
     * Sales adds/modifies the lead's requested bundle items (sale stages only).
     *
     * @param  array<int, array<string, mixed>>  $products
     */
    public function execute(Lead $lead, array $products): Lead
    {
        if (! $lead->isInSaleStage()) {
            throw ValidationException::withMessages([
                'lead' => 'افزودن محصول فقط در مرحله فروش امکان‌پذیر است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $products) {
            $lead->items()->where('type', 'bundle')->delete();

            foreach ($products as $row) {
                (new CreateLeadItemAction)->execute($lead, [
                    'type' => 'bundle',
                    'bundle_id' => $row['bundle_id'],
                    'quantity' => $row['quantity'] ?? 1,
                ]);
            }

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
