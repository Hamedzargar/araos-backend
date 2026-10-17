<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetLeadProductsAction
{
    /**
     * Sales adds/modifies the lead's requested products (sale stages only).
     *
     * @param  array<int, array<string, mixed>>  $products
     *
     * @throws ValidationException when the lead is not in a sale stage.
     */
    public function execute(Lead $lead, array $products): Lead
    {
        if (! $lead->isInSaleStage()) {
            throw ValidationException::withMessages([
                'lead' => 'افزودن محصول فقط در مرحله فروش امکان‌پذیر است.',
            ]);
        }

        return DB::transaction(function () use ($lead, $products) {
            (new SyncLeadBundlesAction)->execute($lead, $products);

            return (new RecalculateLeadAction)->execute($lead->fresh());
        });
    }
}
