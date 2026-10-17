<?php

namespace App\Actions\Crm;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class SyncLeadBundlesAction
{
    /**
     * Replace the lead's requested bundles.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function execute(Lead $lead, array $rows): void
    {
        DB::transaction(function () use ($lead, $rows) {
            $keepIds = [];

            foreach ($rows as $row) {
                $bundle = $lead->bundles()->firstOrNew(['bundle_id' => (int) $row['bundle_id']]);
                $bundle->quantity = $row['quantity'] ?? 1;
                $bundle->bundle_needed_date = $row['bundle_needed_date'] ?? null;
                $bundle->save();

                $keepIds[] = $bundle->id;
            }

            $lead->bundles()->whereNotIn('id', $keepIds ?: [0])->delete();
        });
    }
}
