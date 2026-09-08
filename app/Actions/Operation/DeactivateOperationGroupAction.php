<?php

namespace App\Actions\Operation;

use App\Enums\OperationDeactivationBehavior;
use App\Models\OperationGroup;
use Illuminate\Support\Facades\DB;

class DeactivateOperationGroupAction
{
    /**
     * When an Admin pauses an Operation Group, apply a chosen behavior across
     * linked bundles (optionally filtered by Category or specific Products).
     *
     * Note: bundle customizations (the former operation→bundle linkage) were
     * superseded by BOM + brandings, so no bundles are linked anymore.
     *
     * @param  array<int, int>  $categoryIds
     * @param  array<int, int>  $productIds
     */
    public function execute(OperationGroup $group, OperationDeactivationBehavior $behavior, array $categoryIds = [], array $productIds = []): array
    {
        DB::transaction(function () use ($group) {
            $group->update(['is_active' => false, 'paused_at' => now()]);
        });

        return [
            'affected_bundles' => 0,
            'behavior' => $behavior->value,
        ];
    }
}