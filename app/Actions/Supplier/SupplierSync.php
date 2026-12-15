<?php

namespace App\Actions\Supplier;

use App\Models\Supplier;

/**
 * Shared nested-resource sync logic for the supplier wizard payload
 * (work_areas, connected_goods, documents).
 */
trait SupplierSync
{
    /**
     * Replace the supplier's work areas from a list of taxonomy ids.
     */
    protected function syncWorkAreas(Supplier $supplier, array $workAreaIds): void
    {
        $supplier->workAreas()->sync($workAreaIds);
    }

    /**
     * Replace the supplier's categories from a list of taxonomy ids.
     */
    protected function syncCategories(Supplier $supplier, array $categoryIds): void
    {
        $supplier->categories()->sync($categoryIds);
    }

    /**
     * Replace the supplier's phone rows. Exactly one row is the default.
     */
    protected function syncPhones(Supplier $supplier, array $phones): void
    {
        $supplier->phones()->delete();

        $hasDefault = collect($phones)->contains(fn ($phone) => (bool) ($phone['is_default'] ?? false));

        foreach (array_values($phones) as $index => $phone) {
            $supplier->phones()->create([
                'type' => $phone['type'] ?? 'phone',
                'number' => $phone['number'],
                'extension' => $phone['extension'] ?? null,
                'label' => $phone['label'] ?? null,
                'is_default' => $hasDefault
                    ? (bool) ($phone['is_default'] ?? false)
                    : $index === 0,
            ]);
        }
    }

    /**
     * Replace the supplier's bank accounts. Exactly one row is the default.
     */
    protected function syncBankAccounts(Supplier $supplier, array $accounts): void
    {
        $supplier->bankAccounts()->delete();

        $hasDefault = collect($accounts)->contains(fn ($account) => (bool) ($account['is_default'] ?? false));

        foreach (array_values($accounts) as $index => $account) {
            $supplier->bankAccounts()->create([
                'bank_name' => $account['bank_name'],
                'account_holder' => $account['account_holder'],
                'account_number' => $account['account_number'],
                'card_number' => $account['card_number'],
                'sheba_number' => $account['sheba_number'],
                'is_default' => $hasDefault
                    ? (bool) ($account['is_default'] ?? false)
                    : $index === 0,
            ]);
        }
    }

    /**
     * Replace the supplier's connected goods (product_supplier pivot).
     */
    protected function syncConnectedGoods(Supplier $supplier, array $connectedGoods): void
    {
        $productIds = array_map(fn ($goods) => $goods['id'], $connectedGoods);

        $supplier->connectedGoods()->sync($productIds);
    }

    /**
     * Replace the supplier's documents.
     */
    protected function syncDocuments(Supplier $supplier, array $documents): void
    {
        $supplier->documents()->delete();

        foreach ($documents as $document) {
            $supplier->documents()->create([
                'kind' => $document['kind'],
                'media_id' => $document['media_id'],
                'file_name' => $document['file_name'] ?? null,
            ]);
        }
    }
}
