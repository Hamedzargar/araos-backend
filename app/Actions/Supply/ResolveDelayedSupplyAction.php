<?php

namespace App\Actions\Supply;

use App\Models\SupplyOrder;

/**
 * Creates the delayed supply order for the part of a control event that cannot
 * be covered by unreserved warehouse stock. The new order is linked to the
 * parent order and follows the normal supply-order flow.
 */
class ResolveDelayedSupplyAction
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{covered: int, supply_order: SupplyOrder|null, uncovered: int}
     */
    public function execute(SupplyOrder $parent, array $data, ?int $adminId = null): array
    {
        $parent->loadMissing('component');
        $component = $parent->component;

        if (! $component) {
            return ['covered' => 0, 'supply_order' => null, 'uncovered' => 0];
        }

        return (new ResolveDelayedComponentSupplyAction)->execute($component, $parent, $data, $adminId);
    }
}
